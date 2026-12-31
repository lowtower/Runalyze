<?php

namespace App\Entity\Adapter;

use App\Bridge\Activity\Calculation\ClimbFinder;
use App\Bridge\Activity\Calculation\ClimbScoreCalculator;
use App\Bridge\Activity\Calculation\FietsIndex;
use App\Bridge\Activity\Calculation\FlatOrHillyAnalyzer;
use App\Bridge\Activity\Calculation\HeartRateEnergyModel;
use App\Bridge\Activity\Calculation\NightDetector;
use App\Bridge\Activity\Calculation\PowerCalculator;
use App\Bridge\Activity\Calculation\TrimpCalculator;
use App\Bridge\Activity\Calculation\VO2maxCalculator;
use App\Component\Account\Gender;
use App\Component\Activity\StrokeType;
use App\Component\Activity\Value\EnergySource;
use App\Component\Activity\Weather\WeatherCondition;
use App\Component\Date\LocalTime;
use App\Entity\Route;
use App\Entity\Trackdata;
use App\Entity\Training;
use App\Entity\Type;
use App\Services\ElevationCorrection\StepwiseElevationProfileFixer;
use App\Services\Import\TimezoneLookup;
use DateTimeImmutable;
use DateTimeZone;
use League\Geotools\Geohash\Geohash;

class ActivityAdapter
{
    public function __construct(
        protected Training $Activity
    ) {}

    public function setAccountToRelatedEntities(): void
    {
        $account = $this->Activity->getAccount();

        $this->Activity->getRoute()?->setAccount($account);
        $this->Activity->getTrackdata()?->setAccount($account);
        $this->Activity->getSwimdata()?->setAccount($account);
        $this->Activity->getHrv()?->setAccount($account);
        $this->Activity->getRaceresult()?->setAccount($account);
    }

    /**
     * @param DateTimeImmutable $now local time of the account as UTC
     */
    public function isNotOlderThanXDays(int $days, DateTimeImmutable $now): bool
    {
        return $now->diff(new LocalTime($this->Activity->getTime()))
            ->days <= $days;
    }

    public function isRunning(): bool
    {
        return $this->Activity->hasSport()
            && $this->Activity->getSport()
                ->getInternalSport()
                ->isRunning();
    }

    public function isCycling(): bool
    {
        return $this->Activity->hasSport()
            && $this->Activity->getSport()
                ->getInternalSport()
                ->isCycling();
    }

    public function isSwimming(): bool
    {
        return $this->Activity->hasSport()
            && $this->Activity->getSport()
                ->getInternalSport()
                ->isSwimming();
    }

    /**
     * @return int [bpm]
     */
    public function getAverageHeartRateWithFallbackToTypeOrSport(): int
    {
        if ($this->Activity->getPulseAvg() > 0) {
            return $this->Activity->getPulseAvg();
        }

        if ($this->Activity->getType() instanceof Type) {
            return $this->Activity->getType()
                ->getHrAvg();
        }

        if ($this->Activity->hasSport()) {
            return $this->Activity->getSport()
                ->getHfavg();
        }

        return 0;
    }

    public function setActivityIdIfEmpty(): void
    {
        if ($this->Activity->getActivityId() === null) {
            $this->Activity->setActivityId((int) floor($this->Activity->getTime() / 60.0) * 60);
        }
    }

    public function updateSimpleCalculatedValues(): void
    {
        $this->calculateStrideLength();
        $this->calculateVerticalRatio();
    }

    protected function calculateStrideLength(): void
    {
        $strideLength = null;

        if ($this->isRunning() && $this->Activity->getS() > 0 && $this->Activity->getCadence() > 0 && $this->Activity->getDistance() > 0) {
            $strideLength = (int) round($this->Activity->getDistance() * 1000.0 * 100.0 / ($this->Activity->getCadence() * 2.0 / 60.0 * $this->Activity->getS()));

            if ($strideLength > 255) {
                $strideLength = null;
            }
        }

        $this->Activity->setStrideLength($strideLength);
    }

    protected function calculateVerticalRatio(): void
    {
        $verticalRatio = null;

        if ($this->Activity->getVerticalOscillation() > 0 && $this->Activity->getStrideLength() > 0) {
            $verticalRatio = (int) round(100.0 * $this->Activity->getVerticalOscillation() / $this->Activity->getStrideLength());
        }

        $this->Activity->setVerticalRatio($verticalRatio);
    }

    public function isRelevantForCurrentMarathonShape(int $numberOfDaysToConsiderForShape, DateTimeImmutable $now): bool
    {
        return
            $this->isRunning()
            && $this->isNotOlderThanXDays($numberOfDaysToConsiderForShape, $now)
        ;
    }

    public function isRelevantForCurrentEffectiveVO2maxShape(int $numberOfDaysToConsiderForShape, DateTimeImmutable $now): bool
    {
        return
            $this->isRunning()
            && $this->Activity->getUseVO2max()
            && $this->Activity->getVO2max() > 0.0
            && $this->isNotOlderThanXDays($numberOfDaysToConsiderForShape, $now)
        ;
    }

    public function isEnergyConsumptionEmpty(): bool
    {
        return $this->Activity->getKcal() === null || $this->Activity->getKcal() === 0;
    }

    public function calculateEnergyConsumptionIfEmpty(?HeartRateEnergyModel $heartRateModel = null): void
    {
        if (! $this->isEnergyConsumptionEmpty()) {
            return;
        }

        $estimate = $heartRateModel?->estimate($this->Activity->getPulseAvg() ?? 0, $this->Activity->getS() ?? 0.0);

        if ($estimate !== null) {
            $this->Activity->setKcal($estimate);
        } elseif ($this->Activity->hasSport()) {
            $energyConsumption = $this->Activity->getSport()
                ->getKcal() * $this->Activity->getS() / 3600.0;

            $this->Activity->setKcal($energyConsumption > 0 ? (int) $energyConsumption : null);
        }

        $this->Activity->setKcalSource($this->Activity->getKcal() > 0 ? EnergySource::Estimated : null);
    }

    /**
     * @param int $heartRateMaximum [bpm]
     * @param int $heartRateResting [bpm]
     */
    public function calculateTrimp(Gender $gender, int $heartRateMaximum, int $heartRateResting): void
    {
        $calculator = new TrimpCalculator();
        $calculator->calculateFor($this->Activity, $gender, $heartRateMaximum, $heartRateResting);
    }

    /**
     * @param int $heartRateMaximum [bpm]
     * @param int $correctionForPositiveElevation [m]
     * @param int $correctionForNegativeElevation [m]
     */
    public function calculateEffectiveVO2max(int $heartRateMaximum, int $correctionForPositiveElevation, int $correctionForNegativeElevation): void
    {
        $calculator = new VO2maxCalculator();
        $calculator->calculateFor($this->Activity, $heartRateMaximum, $correctionForPositiveElevation, $correctionForNegativeElevation);
    }

    public function removeEffectiveVO2max(): void
    {
        $this->Activity->setVO2maxByTime(null);
        $this->Activity->setVO2max(null);
        $this->Activity->setVO2maxWithElevation(null);
    }

    public function calculatePower(): void
    {
        $calculator = new PowerCalculator();
        $calculator->calculateFor($this->Activity);
    }

    public function removePower(): void
    {
        $this->Activity->setPowerCalculated(null);
        $this->Activity->setPower(null);

        $this->Activity->getTrackdata()?->setPower(null);
    }

    public function removeWeather(): void
    {
        $this->Activity->setWeatherid(WeatherCondition::Unknown->value);
        $this->Activity->setWeatherSource(null);
        // #TSC do not remove temperature for indoor sports
        // $this->Activity->setTemperature(null);
        $this->Activity->setWindSpeed(null);
        $this->Activity->setWindDeg(null);
        $this->Activity->setPressure(null);
        $this->Activity->setHumidity(null);
    }

    public function calculateIfActivityWasAtNight(): void
    {
        if ($this->Activity->getRoute() instanceof Route && $this->Activity->getRoute()->hasGeohashes()) {
            $this->Activity->setNight(new NightDetector()->isActivityAtNight($this->Activity));
        } else {
            $this->Activity->setNight(null);
        }
    }

    public function calculateValuesForSwimming(): void
    {
        $this->calculateTotalNumberOfStrokes();
        $this->calculateSwolf();
    }

    public function calculateTotalNumberOfStrokes(): void
    {
        $strokes = $this->Activity->getSwimdata()?->getStroke();

        $this->Activity->setTotalStrokes($strokes === null ? null : (int) array_sum($strokes));
    }

    public function calculateSwolf(): void
    {
        $swolf = null;
        if ($this->Activity->getTotalStrokes() !== null) {
            $totalTime = 0;
            $numberOfPoints = 0;

            /*
             * Preferred calculation:
             * Use the actual swimming time and ignore break/rest lanes.
             */
            $strokeTypes = $this->Activity->getSwimdata()?->getStroketype();

            if ($strokeTypes !== null) {
                $totalTime = $this->Activity->getS();
                $numberOfPoints = count(array_filter($strokeTypes, static fn (int|float|null $strokeType): bool => $strokeType != StrokeType::Break->value));
            } elseif ($this->Activity->getTrackdata() instanceof Trackdata && $this->Activity->getTrackdata()->hasTime()) {
                /*
                 * Fallback for swimming data without stroke types:
                 * Use the overall time and number of track-data points.
                 */
                $trackDataTime = $this->Activity->getTrackdata()
                    ->getTime();
                if (! empty($trackDataTime)) {
                    $totalTime = end($trackDataTime);
                    $numberOfPoints = count($trackDataTime);
                }
            }

            if ($totalTime > 0 && $numberOfPoints > 0) {
                $swolf = (int) round(($this->Activity->getTotalStrokes() + $totalTime) / $numberOfPoints);
            }
        }

        $this->Activity->setSwolf($swolf);
    }

    public function useElevationFromRoute(): void
    {
        $this->Activity->setElevation($this->Activity->getRoute()?->getElevation());
    }

    public function calculateClimbScore(): void
    {
        $route = $this->Activity->getRoute();
        $distances = $this->Activity->getTrackdata()?->getDistance() ?? [];

        if (! $route instanceof Route || ! $route->hasElevations() || $distances === []) {
            $this->Activity->setPercentageHilly(null);
            $this->Activity->setClimbScore(null);

            return;
        }

        $originalElevations = $route->getElevationsCorrected();

        if ($originalElevations !== null) {
            $route->setElevationsCorrected(
                new StepwiseElevationProfileFixer()
                    ->fixStepwiseElevations($originalElevations, $distances)
            );
        }

        new FlatOrHillyAnalyzer()->calculatePercentageHillyFor($this->Activity);
        new ClimbScoreCalculator(new FietsIndex(), new ClimbFinder())->calculateFor($this->Activity);

        $route->setElevationsCorrected($originalElevations);
    }

    public function guessTimezoneBasedOnCoordinates(TimezoneLookup $timezoneLookup): void
    {
        $route = $this->Activity->getRoute();

        if (
            $this->Activity->getTimezoneOffset() === null
            && $route instanceof Route
            && $route->hasGeohashes()
            && $timezoneLookup->isPossible()
        ) {
            $route->setStartEndGeohashes();

            $startPoint = $route->getStartpoint();

            if ($startPoint !== null) {
                /** @var Geohash $geohashObj */
                $geohashObj = new Geohash()->decode($startPoint);
                $coordinate = $geohashObj->getCoordinate();
                $timezones = $timezoneLookup->getTimezonesForCoordinate((float) $coordinate->getLongitude(), (float) $coordinate->getLatitude());
                $this->Activity->setTimezoneOffset($this->getCommonTimezoneOffset($timezones));
            }
        }
    }

    /**
     * @param list<string> $timezones
     *
     * @return int|null offset in minutes, null if the timezones differ at the time of the activity
     */
    private function getCommonTimezoneOffset(array $timezones): ?int
    {
        $time = new LocalTime($this->Activity->getTime());
        $offsets = array_unique(array_map(
            static fn (string $timezone): int => intdiv($time->toInstant(null, new DateTimeZone($timezone))->getOffset(), 60),
            $timezones
        ));

        return count($offsets) === 1 ? $offsets[0] : null;
    }
}
