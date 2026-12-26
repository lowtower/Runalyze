<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use InvalidArgumentException;
use Runalyze\Athlete;
use Runalyze\Bundle\CoreBundle\Component\Activity\Tool\TrimpFormula;
use Runalyze\Model\Activity;
use Runalyze\Model\Route;
use Runalyze\Model\Trackdata;
use Runalyze\Sports\Running\VO2max\EffectiveVO2max;

final readonly class ActivityCalculator
{
    public function __construct(
        private Activity\Entity $activity,
        private ?Trackdata\Entity $trackdata = null,
        private ?Route\Entity $route = null
    ) {}

    public function estimateVO2maxByTime(): string
    {
        $vo2max = new EffectiveVO2max();
        $vo2max->fromPace($this->activity->distance(), $this->activity->duration());

        return $vo2max->uncorrectedValue();
    }

    public function estimateVO2maxByHeartRate(int $heartRateMaximum, ?float $distance = null): string
    {
        $distance ??= $this->activity->distance();

        $vo2max = new EffectiveVO2max();
        $vo2max->fromPaceAndHR(
            $distance,
            $this->activity->duration(),
            (int) $this->activity->hrAvg() / $heartRateMaximum
        );

        return $vo2max->value();
    }

    public function estimateVO2maxByHeartRateWithElevation(int $heartRateMaximum, int $positiveCorrection, int $negativeCorrection): string
    {
        [$up, $down] = $this->elevations();

        return $this->estimateVO2maxByHeartRate($heartRateMaximum, $this->correctedDistance($up, $down, $positiveCorrection, $negativeCorrection));
    }

    /**
     * @return array{?int, ?int} Ascent and descent in metres.
     */
    public function elevations(): array
    {
        if ($this->route instanceof Route\Entity) {
            if ($this->route->elevationUp() > 0 || $this->route->elevationDown() > 0) {
                return [$this->route->elevationUp(), $this->route->elevationDown()];
            }

            return [$this->route->elevation(), $this->route->elevation()];
        }

        return [$this->activity->elevation(), $this->activity->elevation()];
    }

    public function correctedDistance(?int $up, ?int $down, int $positiveCorrection, int $negativeCorrection): float
    {
        return new ElevationDistanceModifier(
            $this->activity->distance(),
            $up,
            $down,
            $positiveCorrection,
            $negativeCorrection
        )->correctedDistance();
    }

    public function needsFallbackHeartRate(): bool
    {
        return ! $this->hasTrackHeartRate() && $this->activity->hrAvg() <= 0;
    }

    /**
     * @throws InvalidArgumentException if the trackdata arrays are inconsistent
     */
    public function calculateTrimp(Athlete $athlete, int $fallbackHeartRate): float
    {
        $formula = new TrimpFormula($athlete);

        if ($this->trackdata instanceof Trackdata\Entity && $this->trackdata->has(Trackdata\Entity::HEARTRATE)) {
            return round($formula->valueForTimeSeries($this->trackdata->heartRate(), $this->trackdata->time()));
        }

        $heartRate = $this->activity->hrAvg() > 0 ? $this->activity->hrAvg() : $fallbackHeartRate;

        return round($formula->valueFor([
            $heartRate => $this->activity->duration(),
        ]));
    }

    private function hasTrackHeartRate(): bool
    {
        return $this->trackdata instanceof Trackdata\Entity && $this->trackdata->has(Trackdata\Entity::HEARTRATE);
    }
}
