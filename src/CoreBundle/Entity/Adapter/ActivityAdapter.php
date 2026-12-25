<?php

namespace Runalyze\Bundle\CoreBundle\Entity\Adapter;

use DateTimeZone;
use League\Geotools\Geohash\Geohash;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\ClimbFinder;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\ClimbScoreCalculator;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\FietsIndex;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\FlatOrHillyAnalyzer;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\HeartRateEnergyModel;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\NightDetector;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\PowerCalculator;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\TrimpCalculator;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\VO2maxCalculator;
use Runalyze\Bundle\CoreBundle\Entity\Route;
use Runalyze\Bundle\CoreBundle\Entity\Trackdata;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Entity\Type;
use Runalyze\Bundle\CoreBundle\Services\Import\TimezoneLookup;
use Runalyze\Profile\FitSdk\StrokeTypeProfile;
use Runalyze\Profile\Weather\WeatherConditionProfile;
use Runalyze\Service\ElevationCorrection\StepwiseElevationProfileFixer;
use Runalyze\Util\LocalTime;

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

    public function getAgeOfActivity(): int
    {
        return LocalTime::now() - $this->Activity->getTime();
    }

    public function isNotOlderThanXDays(int $days): bool
    {
        return new LocalTime()->diff(new LocalTime($this->Activity->getTime()))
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

    public function isRelevantForCurrentMarathonShape(int $numberOfDaysToConsiderForShape): bool
    {
        return
            $this->isRunning()
            && $this->isNotOlderThanXDays($numberOfDaysToConsiderForShape)
        ;
    }

    public function isRelevantForCurrentEffectiveVO2maxShape(int $numberOfDaysToConsiderForShape): bool
    {
        return
            $this->isRunning()
            && $this->Activity->getUseVO2max()
            && $this->Activity->getVO2max() > 0.0
            && $this->isNotOlderThanXDays($numberOfDaysToConsiderForShape)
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
    }

    /**
     * @param int $gender enum, see \Runalyze\Profile\Athlete\Gender
     * @param int $heartRateMaximum [bpm]
     * @param int $heartRateResting [bpm]
     */
    public function calculateTrimp(int $gender, int $heartRateMaximum, int $heartRateResting): void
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
        $this->Activity->setWeatherid(WeatherConditionProfile::UNKNOWN);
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
                $numberOfPoints = count(array_filter($strokeTypes, static fn (int|float|null $strokeType): bool => $strokeType != StrokeTypeProfile::BREAK));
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
                new StepwiseElevationProfileFixer(5, StepwiseElevationProfileFixer::METHOD_VARIABLE_GROUP_SIZE)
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
                $timezone = $timezoneLookup->getTimezoneForCoordinate((float) $coordinate->getLongitude(), (float) $coordinate->getLatitude());
                $this->updateTimezoneForActivity($timezone);
            }
        }
    }

    protected function updateTimezoneForActivity(?string $timezone): void
    {
        if ($timezone === null) {
            return;
        }

        $newOffset = intdiv(new LocalTime($this->Activity->getTime())->toInstant(null, new DateTimeZone($timezone))->getOffset(), 60);

        if ($this->Activity->getTimezoneOffset() !== null) {
            $this->Activity->setTime($this->Activity->getTime() + 60 * ($newOffset - $this->Activity->getTimezoneOffset()));
        }

        $this->Activity->setTimezoneOffset($newOffset);
    }
}
