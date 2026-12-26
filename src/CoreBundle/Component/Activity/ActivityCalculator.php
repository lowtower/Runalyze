<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Account\Athlete;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\RouteSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Tool\TrimpFormula;
use Runalyze\Bundle\CoreBundle\Component\Running\DanielsGilbertFormula;

final readonly class ActivityCalculator
{
    public function __construct(
        private ActivityDetails $activity,
        private ?TrackSeries $trackdata = null,
        private ?RouteSeries $route = null
    ) {}

    /**
     * @return float [ml/kg/min]
     */
    public function estimateVO2maxByTime(): float
    {
        return round(new DanielsGilbertFormula()->estimateFromRaceResult($this->activity->distance(), $this->activity->duration()), 2);
    }

    /**
     * @return float [ml/kg/min]
     */
    public function estimateVO2maxByHeartRate(int $heartRateMaximum, ?float $distance = null): float
    {
        return round(new DanielsGilbertFormula()->estimateFromHeartRate(
            $distance ?? $this->activity->distance(),
            $this->activity->duration(),
            (int) $this->activity->hrAvg() / $heartRateMaximum
        ), 2);
    }

    /**
     * @return float [ml/kg/min]
     */
    public function estimateVO2maxByHeartRateWithElevation(int $heartRateMaximum, int $positiveCorrection, int $negativeCorrection): float
    {
        [$up, $down] = $this->elevations();

        return $this->estimateVO2maxByHeartRate($heartRateMaximum, $this->correctedDistance($up, $down, $positiveCorrection, $negativeCorrection));
    }

    /**
     * @return array{?int, ?int} Ascent and descent in metres.
     */
    public function elevations(): array
    {
        if ($this->route instanceof RouteSeries) {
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

        if ($this->trackdata instanceof TrackSeries && $this->trackdata->has(TrackSeries::HEARTRATE)) {
            return round($formula->valueForTimeSeries($this->trackdata->heartRate(), $this->trackdata->time()));
        }

        $heartRate = $this->activity->hrAvg() > 0 ? $this->activity->hrAvg() : $fallbackHeartRate;

        return round($formula->valueFor([
            $heartRate => $this->activity->duration(),
        ]));
    }

    private function hasTrackHeartRate(): bool
    {
        return $this->trackdata instanceof TrackSeries && $this->trackdata->has(TrackSeries::HEARTRATE);
    }
}
