<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use InvalidArgumentException;
use Runalyze\Athlete;
use Runalyze\Calculation\Elevation\DistanceModifier;
use Runalyze\Calculation\Trimp\Calculator as TrimpCalculator;
use Runalyze\Calculation\Trimp\DataCollector;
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
        $modifier = new DistanceModifier($this->activity->distance(), $up, $down);
        $modifier->setCorrectionValues($positiveCorrection, $negativeCorrection);

        return $modifier->correctedDistance();
    }

    public function needsFallbackHeartRate(): bool
    {
        return ! $this->hasTrackHeartRate() && $this->activity->hrAvg() <= 0;
    }

    /**
     * @throws InvalidArgumentException if the heart-rate histogram is empty or the trackdata arrays are inconsistent
     */
    public function calculateTrimp(Athlete $athlete, int $fallbackHeartRate): float
    {
        if ($this->trackdata instanceof Trackdata\Entity && $this->trackdata->has(Trackdata\Entity::HEARTRATE)) {
            $data = new DataCollector($this->trackdata->heartRate(), $this->trackdata->time())->result();
        } else {
            $heartRate = $this->activity->hrAvg() > 0 ? $this->activity->hrAvg() : $fallbackHeartRate;
            $data = [
                (int) $heartRate => $this->activity->duration(),
            ];
        }

        return round(new TrimpCalculator($athlete, $data)->value());
    }

    private function hasTrackHeartRate(): bool
    {
        return $this->trackdata instanceof Trackdata\Entity && $this->trackdata->has(Trackdata\Entity::HEARTRATE);
    }
}
