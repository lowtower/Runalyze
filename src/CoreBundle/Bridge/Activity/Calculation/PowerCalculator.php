<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation;

use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Math\Distribution;
use Runalyze\Bundle\CoreBundle\Entity\Trackdata;
use Runalyze\Bundle\CoreBundle\Entity\Training;

/**
 * Estimates the power of cyclists from speed and grade
 *
 * @see http://www.blog.ultracycle.net/2010/05/cycling-power-calculations
 */
class PowerCalculator
{
    /**
     * [m/s²]
     */
    private const float GRAVITY = 9.81;

    /**
     * From 0.001 for a wooden track to 0.008 for bad asphalt
     */
    private const float ROLLING_RESISTANCE_COEFFICIENT = 0.004;

    private const float DRAG_COEFFICIENT = 0.5;

    /**
     * Rider and bike [m²]
     */
    private const float FRONTAL_AREA = 0.5;

    /**
     * At sea level, 1.056 at 1500 m and 0.905 at 3000 m [kg/m³]
     */
    private const float AIR_DENSITY = 1.226;

    /**
     * The grade is calculated for at most this number of sections
     */
    private const int MAXIMAL_GRADE_SECTIONS = 1000;

    /**
     * @param float $athleteWeight [kg]
     * @param float $bikeWeight [kg]
     */
    public function calculateFor(Training $activity, float $athleteWeight = 75.0, float $bikeWeight = 0.0): void
    {
        $isMeasured = $activity->isPowerCalculated() === false;

        if ($isMeasured) {
            return;
        }

        $elevations = $activity->getRoute()?->getElevations() ?? [];
        $trackdata = $activity->getTrackdata();

        if (
            $this->isCyclingActivity($activity)
            && $elevations !== []
            && $trackdata instanceof Trackdata
            && $trackdata->hasTime()
            && $trackdata->hasDistance()
        ) {
            $series = new TrackSeries([
                TrackSeries::TIME => $trackdata->getTime(),
                TrackSeries::DISTANCE => $trackdata->getDistance(),
            ]);
            $power = $series->has(TrackSeries::TIME) && $series->has(TrackSeries::DISTANCE)
                ? $this->calculateSeries($series->time(), $series->distance(), $elevations, $athleteWeight + $bikeWeight)
                : [];

            $trackdata->setPower($power);
            $activity->setPower($power === [] ? 0 : (int) round(Distribution::fromTimeSeries($power, $series->time())->mean()));
            $activity->setPowerCalculated(true);
        } elseif ($activity->isPowerCalculated() === true) {
            $activity->setPower(null);
            $activity->setPowerCalculated(null);
        }
    }

    private function isCyclingActivity(Training $activity): bool
    {
        return $activity->hasSport()
            && $activity->getSport()
                ->getInternalSport()
                ->isCycling();
    }

    /**
     * @param array<int, float|int|numeric-string|null> $times [s]
     * @param array<int, float|int|numeric-string|null> $distances [km]
     * @param array<int, float|int|numeric-string|null> $elevations [m]
     * @param float $weight rider and bike [kg]
     * @return list<float> [W], the last point repeats the previous value
     */
    private function calculateSeries(array $times, array $distances, array $elevations, float $weight): array
    {
        $lastIndex = count($times) - 1;
        $sectionSize = (int) ceil(count($times) / self::MAXIMAL_GRADE_SECTIONS);
        $weightForce = $weight * self::GRAVITY;
        $rollingResistance = $weightForce * self::ROLLING_RESISTANCE_COEFFICIENT;
        $dragFactor = 0.5 * self::FRONTAL_AREA * self::DRAG_COEFFICIENT * self::AIR_DENSITY;
        $grade = 0.0;
        $power = [];

        for ($i = 0; $i < $lastIndex; ++$i) {
            if ($i % $sectionSize === 0) {
                $end = min($i + $sectionSize, $lastIndex);
                $distance = ($distances[$end] - $distances[$i]) * 1000;
                $grade = $distance == 0 ? 0.0 : ($elevations[$end] - $elevations[$i]) / $distance;
            }

            $duration = $times[$i + 1] - $times[$i];

            if ($duration > 0) {
                $speed = ($distances[$i + 1] - $distances[$i]) * 1000 / $duration;
                $force = $rollingResistance + $dragFactor * $speed * $speed + $weightForce * $grade;
                $power[] = round(max($force * $speed, 0));
            } else {
                $power[] = 0.0;
            }
        }

        $power[] = $power[$lastIndex - 1] ?? 0.0;

        return $power;
    }
}
