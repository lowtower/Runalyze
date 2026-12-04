<?php

namespace Runalyze\Bundle\CoreBundle\Services\Import;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityContext;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Hrv;
use Runalyze\Bundle\CoreBundle\Entity\Raceresult;
use Runalyze\Bundle\CoreBundle\Entity\Route;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Entity\Swimdata;
use Runalyze\Bundle\CoreBundle\Entity\Trackdata;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Entity\Type;
use Runalyze\Bundle\CoreBundle\Repository\EquipmentRepository;
use Runalyze\Bundle\CoreBundle\Repository\SportRepository;
use Runalyze\Bundle\CoreBundle\Repository\TypeRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Parser\Activity\Common\Data\ActivityData;
use Runalyze\Parser\Activity\Common\Data\ActivityDataContainer;
use Runalyze\Parser\Activity\Common\Data\FitDetails;
use Runalyze\Parser\Activity\Common\Data\Metadata;
use Runalyze\Parser\Activity\Common\Data\WeatherData;
use Runalyze\Profile\Sport\Mapping\EnglishLanguageMapping;
use Runalyze\Profile\Sport\SportProfile;
use Runalyze\Translation\TranslatorRegistry;
use RuntimeException;
use Symfony\Contracts\Translation\TranslatorInterface;

class ActivityDataContainerToActivityContextConverter
{
    /**
     * @var int number of decimals
     */
    // #TSC change to a precision of 3 not meaninful, because the database has only 2
    public const int DISTANCE_PRECISION_FOR_ACTIVITY_DATA = 2;

    /**
     * @var int number of decimals
     */
    public const int DISTANCE_PRECISION_FOR_TRACK_DATA = 5;

    private readonly TranslatorInterface $translator;

    public function __construct(
        protected SportRepository $SportRepository,
        protected TypeRepository $TypeRepository,
        protected EquipmentRepository $EquipmentRepository,
        protected ConfigurationManager $ConfigurationManager,
        protected ?Account $Account = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
    }

    public function setAccount(Account $account): void
    {
        $this->Account = $account;
    }

    public function getActivityFor(ActivityDataContainer $container, ?Account $account = null): Training
    {
        if ($account instanceof Account) {
            $this->Account = $account;
        }

        $activity = new Training();
        $activity->setAccount($this->Account);

        $this->setActivityDetailsFor($activity, $container);
        $this->setTrackdataFor($activity, $container);
        $this->setSwimdataFor($activity, $container);
        $this->setRouteFor($activity, $container);
        $this->setHrvFor($activity, $container);
        $this->setRaceResultFor($activity, $container);

        return $activity;
    }

    public function getContextFor(ActivityDataContainer $container, ?Account $account = null): ActivityContext
    {
        $activity = $this->getActivityFor($container, $account);

        return new ActivityContext(
            $activity,
            $activity->getTrackdata(),
            $activity->getSwimdata(),
            $activity->getRoute(),
            $activity->getHrv(),
            $activity->getRaceresult()
            ,
            $this->translator
        );
    }

    protected function setActivityDetailsFor(Training $activity, ActivityDataContainer $container): void
    {
        $this->setActivityMetadataFor($activity, $container->Metadata);
        $this->setActivityDataFor($activity, $container->ActivityData);
        $this->setActivityFitDetailsFor($activity, $container->FitDetails);
        $this->setActivityWeatherDataFor($activity, $container->WeatherData);

        $container->Rounds->roundDurations();
        $activity->setSplits($container->Rounds);
    }

    protected function setActivityMetadataFor(Training $activity, Metadata $metadata): void
    {
        $activity->setTime($metadata->getTimestamp() ?? time());
        $activity->setTimezoneOffset($metadata->getTimezoneOffset());
        $activity->setActivityId($metadata->getActivityId());
        $activity->setCreator($metadata->getCreator());
        $activity->setCreatorDetails($metadata->getCreatorDetails());

        // TSC: set the uploaded-file name
        if (! empty($metadata->getDescription()) && $metadata->getDescription() !== $metadata->getUploadedFilename()) {
            // description exists and is not the same as the filename, so set existing description and filename as title
            $activity->setTitle($metadata->getDescription() . ' / ' . $metadata->getUploadedFilename());
        } else {
            $activity->setTitle($metadata->getUploadedFilename());
        }

        $activity->setNotes($metadata->getNotes());

        $this->tryToSetSportFor($activity, $metadata);
        $this->tryToSetTypeFor($activity, $metadata);
        $this->tryToSetEquipmentFor($activity, $metadata->getEquipmentNames());
    }

    /**
     * @throws RuntimeException if the account has no sport configured at all
     */
    protected function tryToSetSportFor(Training $activity, Metadata $metadata): void
    {
        $sport = null;
        $internalId = $this->getInternalSportIdFrom($metadata);

        if ($internalId !== null) {
            $sport = $this->SportRepository->findInternalIdFor($internalId, $this->Account);
        }

        $sport ??= $this->SportRepository->findThisOrAny(
            $this->ConfigurationManager->getList($this->Account)
                ->getGeneral()
                ->getMainSport(),
            $this->Account
        );

        if (! $sport instanceof Sport) {
            throw new RuntimeException(sprintf(
                'Cannot import activity: account #%d has no sport configured.',
                $this->Account->getId()
            ));
        }

        $activity->setSport($sport);
        $activity->setPublic(! $sport->getDefaultPrivacy());

        if ($sport->getDefaultType() instanceof Type) {
            $activity->setType($sport->getDefaultType());
        }
    }

    protected function getInternalSportIdFrom(Metadata $metadata): ?int
    {
        if ($metadata->getInternalSportId() !== null) {
            return $metadata->getInternalSportId();
        }

        if ($metadata->getSportName() !== '') {
            $internalId = new EnglishLanguageMapping()->toInternal($metadata->getSportName());

            if ($internalId != SportProfile::GENERIC) {
                return $internalId;
            }
        }

        return null;
    }

    protected function tryToSetTypeFor(Training $activity, Metadata $metadata): void
    {
        $type = null;

        // #TSC: first set a possible type from the typeName (can be interval or from the evaluation)
        $typeName = $metadata->getTypeName();

        if ($typeName !== '') {
            $type = $this->TypeRepository->findForNameAndAccount($typeName, $this->Account, $activity->getSport());
            // #TSC if the name not found, try it with the short-cut
            $type ??= $this->TypeRepository->findForShortCutAndAccount($typeName, $this->Account, $activity->getSport());
        }

        // #TSC: if not set, try from workoutName
        if (! $type instanceof Type && ! empty($metadata->getWorkoutName())) {
            $type = $this->TypeRepository->findForNameAndAccount($metadata->getWorkoutName(), $this->Account, $activity->getSport());
        }

        if ($type instanceof Type) {
            $activity->setType($type);
        }
    }

    /**
     * @param string[] $equipmentNames
     */
    protected function tryToSetEquipmentFor(Training $activity, array $equipmentNames): void
    {
        if ($equipmentNames !== []) {
            foreach ($this->EquipmentRepository->findForName($equipmentNames, $this->Account) as $equipment) {
                $activity->addEquipment($equipment);
            }
        }
    }

    protected function setActivityDataFor(Training $activity, ActivityData $activityData): void
    {
        $activity->setS($activityData->Duration);
        $activity->setElapsedTime($activityData->ElapsedTime);
        $activity->setDistance($this->getRoundedValue($activityData->Distance, self::DISTANCE_PRECISION_FOR_ACTIVITY_DATA));
        $activity->setElevation($activityData->Elevation);
        $activity->setKcal($activityData->EnergyConsumption);
        $activity->setKcalInRest($activityData->EnergyInRest); // #TSC
        $activity->setPower($this->getRoundedValue($activityData->AvgPower));
        $activity->setPulseAvg($this->getRoundedValue($activityData->AvgHeartRate));
        $activity->setPulseMax($activityData->MaxHeartRate);
        // #TSC: hr for active rounds
        $activity->setPulseAvgActive($this->getRoundedValue($activityData->AvgHeartRateActive));
        $activity->setMaxHrUser($activityData->MaxHeartRateUser);
        $activity->setHrZoneBounds($activityData->HeartRateZoneBounds);
        $activity->setCadence($this->getRoundedValue($activityData->AvgCadence));
        $activity->setGroundcontact($this->getRoundedValue($activityData->AvgGroundContactTime));
        $activity->setGroundcontactBalance($this->getRoundedValue($activityData->AvgGroundContactBalance));
        $activity->setVerticalOscillation($this->getRoundedValue($activityData->AvgVerticalOscillation));
        $activity->setAvgImpactGsLeft($this->getRoundedValue($activityData->AvgImpactGsLeft, 1));
        $activity->setAvgImpactGsRight($this->getRoundedValue($activityData->AvgImpactGsRight, 1));
        $activity->setAvgBrakingGsLeft($this->getRoundedValue($activityData->AvgBrakingGsLeft, 1));
        $activity->setAvgBrakingGsRight($this->getRoundedValue($activityData->AvgBrakingGsRight, 1));
        $activity->setAvgFootstrikeTypeLeft($this->getRoundedValue($activityData->AvgFootstrikeTypeLeft));
        $activity->setAvgFootstrikeTypeRight($this->getRoundedValue($activityData->AvgFootstrikeTypeRight));
        $activity->setAvgPronationExcursionLeft($this->getRoundedValue($activityData->AvgPronationExcursionLeft, 1));
        $activity->setAvgPronationExcursionRight($this->getRoundedValue($activityData->AvgPronationExcursionRight, 1));
        $activity->setTotalStrokes($activityData->TotalStrokes);
        $activity->setTrimp($activityData->Trimp);
        $activity->setRpe($activityData->RPE);
        $activity->setAvgRespirationRate($activityData->AvgRespirationRate);
        $activity->setMaxRespirationRate($activityData->MaxRespirationRate);
        $activity->setTotalCycles($activityData->TotalCycles);
        $activity->setSplitsAdditional($activityData->SplitsAdditional);
        $activity->setPaceGoal($activityData->PaceGoal);
        $activity->setWithGoal($activityData->WithGoal);
    }

    protected function getRoundedValue(mixed $value, int $precision = 0): int|float|null
    {
        if ($value === null) {
            return null;
        }

        if ($precision === 0) {
            return (int) round($value);
        }

        return round($value, $precision);
    }

    protected function setActivityFitDetailsFor(Training $activity, FitDetails $fitDetails): void
    {
        $activity->setFitVO2maxEstimate($fitDetails->VO2maxEstimate);
        $activity->setFitRecoveryTime($fitDetails->RecoveryTime);
        $activity->setFitHrvAnalysis($fitDetails->HrvAnalysis);
        $activity->setFitTrainingEffectBenefit($fitDetails->TrainingEffectBenefit); // #TSC
        $activity->setFitTrainingEffect($fitDetails->TrainingEffect);
        // #TSC: transfer anaerobic effect from detail(import object) to activity to be saved
        $activity->setFitAnaerobicTrainingEffect($fitDetails->AnaerobicTrainingEffect);
        $activity->setFitPerformanceCondition($fitDetails->PerformanceCondition);
        $activity->setFitPerformanceConditionEnd($fitDetails->PerformanceConditionEnd);
        // #TSC: transfer LTHR from detail(import object) to activity to be saved
        $activity->setFitLactateThresholdHR($fitDetails->LactateThresholdHR);
        $activity->setFitLactateThresholdPace($fitDetails->LactateThresholdPace);
        // #TSC: fit ascent / descent
        $activity->setFitTotalAscent($fitDetails->TotalAscent);
        $activity->setFitTotalDescent($fitDetails->TotalDescent);
        // #TSC: self evaluation
        $activity->setFitSelfEvaluationFeeling($fitDetails->SelfEvaluationFeeling);
        $activity->setFitSelfEvaluationPerceivedEffort($fitDetails->SelfEvaluationPerceivedEffort);
        $activity->setFitLoadPeak($fitDetails->LoadPeak);
        $activity->setFitRunTime($fitDetails->RunTime);
        $activity->setFitWalkTime($fitDetails->WalkTime);
        $activity->setFitStandTime($fitDetails->StandTime);
        $activity->setFitSecondsInHrZones($fitDetails->SecondsInHrZones);
        $activity->setFitSweatLoss($fitDetails->SweatLoss);
    }

    protected function setActivityWeatherDataFor(Training $activity, WeatherData $weatherData): void
    {
        $subConverter = new WeatherDataToActivityConverter();
        $subConverter->setActivityWeatherDataFor($activity, $weatherData);
    }

    protected function setTrackdataFor(Training $activity, ActivityDataContainer $container): void
    {
        $trackData = $this->getTrackdataFor($container);

        if ($trackData instanceof Trackdata) {
            $activity->setTrackdata($trackData);

            if ($trackData->hasPower()) {
                $activity->setPowerCalculated(false);
            }
        }
    }

    protected function getTrackdataFor(ActivityDataContainer $container): ?Trackdata
    {
        $trackData = new Trackdata();
        $trackData->setPauses($container->Pauses);
        $trackData->setTime($container->ContinuousData->Time ?: null);
        $trackData->setDistance($this->getRoundedContinuousDistanceData($container->ContinuousData->Distance));
        $trackData->setHeartrate($container->ContinuousData->HeartRate ?: null);
        $trackData->setCadence($container->ContinuousData->Cadence ?: null);
        $trackData->setPower($container->ContinuousData->Power ?: null);
        $trackData->setTemperature($container->ContinuousData->Temperature ?: null);
        $trackData->setGroundcontact($container->ContinuousData->GroundContactTime ?: null);
        $trackData->setVerticalOscillation($container->ContinuousData->VerticalOscillation ?: null);
        $trackData->setGroundcontactBalance($container->ContinuousData->GroundContactBalance ?: null);
        $trackData->setSmo20($container->ContinuousData->MuscleOxygenation ?: null);
        $trackData->setSmo21($container->ContinuousData->MuscleOxygenation_2 ?: null);
        $trackData->setThb0($container->ContinuousData->TotalHaemoglobin ?: null);
        $trackData->setThb1($container->ContinuousData->TotalHaemoglobin_2 ?: null);
        $trackData->setImpactGsLeft($container->ContinuousData->ImpactGsLeft ?: null);
        $trackData->setImpactGsRight($container->ContinuousData->ImpactGsRight ?: null);
        $trackData->setBrakingGsLeft($container->ContinuousData->BrakingGsLeft ?: null);
        $trackData->setBrakingGsRight($container->ContinuousData->BrakingGsRight ?: null);
        $trackData->setFootstrikeTypeLeft($container->ContinuousData->FootstrikeTypeLeft ?: null);
        $trackData->setFootstrikeTypeRight($container->ContinuousData->FootstrikeTypeRight ?: null);
        $trackData->setPronationExcursionLeft($container->ContinuousData->PronationExcursionLeft ?: null);
        $trackData->setPronationExcursionRight($container->ContinuousData->PronationExcursionRight ?: null);
        $trackData->setPerformanceCondition($container->ContinuousData->PerformanceCondition ?: null);
        $trackData->setRespirationRate($container->ContinuousData->RespirationRate ?: null);

        if ($trackData->isEmpty()) {
            return null;
        }

        return $trackData;
    }

    /**
     * @param array<int|float> $distance [km]
     * @return float[]|null [km]
     */
    protected function getRoundedContinuousDistanceData(array $distance): ?array
    {
        if ($distance === []) {
            return null;
        }

        return array_map(fn ($v): float => round($v, self::DISTANCE_PRECISION_FOR_TRACK_DATA), $distance);
    }

    protected function setSwimdataFor(Training $activity, ActivityDataContainer $container): void
    {
        $swimData = $this->getSwimdataFor($container);

        if ($swimData instanceof Swimdata) {
            $activity->setSwimdata($swimData);
        }
    }

    protected function getSwimdataFor(ActivityDataContainer $container): ?Swimdata
    {
        $swimData = new Swimdata();
        $swimData->setPoolLength($container->ActivityData->PoolLength ?: 0);
        $swimData->setStroke($container->ContinuousData->Strokes ?: null);
        $swimData->setStroketype($container->ContinuousData->StrokeType ?: null);

        if ($swimData->isEmpty()) {
            return null;
        }

        return $swimData;
    }

    protected function setRouteFor(Training $activity, ActivityDataContainer $container): void
    {
        $route = $this->getRouteFor($container);

        if ($route instanceof Route) {
            $activity->setRoute($route);
        }
    }

    protected function getRouteFor(ActivityDataContainer $container): ?Route
    {
        $route = new Route();
        $route->setDistance($container->ActivityData->Distance ?: 0.0);
        $route->setName($container->Metadata->getRouteDescription());
        $route->setElevation((int) $container->ActivityData->Elevation);
        $route->setElevationUp((int) $container->ActivityData->ElevationAscent);
        $route->setElevationDown((int) $container->ActivityData->ElevationDescent);
        // #TSC store Altitude-Barometric flag
        $route->setAltitudeBarometric($container->ContinuousData->IsAltitudeDataBarometric ?? false);

        if ($container->ContinuousData->Altitude !== []) {
            // #TSC do not here store the "$route->setElevationsCorrected($container->ContinuousData->Altitude)"
            // in case of IsAltitudeDataBarometric; this is not necessary anymore
            // TSC: save only the original fields - so if the correction is removed we have the originals
            $route->setElevationsOriginal($container->ContinuousData->Altitude);
        }

        if ($container->ContinuousData->Latitude !== [] && $container->ContinuousData->Longitude !== []) {
            $route->setLatitudesAndLongitudes($container->ContinuousData->Latitude, $container->ContinuousData->Longitude);
        }

        return $route->isEmpty() ? null : $route;
    }

    protected function setHrvFor(Training $activity, ActivityDataContainer $container): void
    {
        $hrv = $this->getHrvFor($container);

        if ($hrv instanceof Hrv) {
            $activity->setHrv($hrv);
        }
    }

    protected function getHrvFor(ActivityDataContainer $container): ?Hrv
    {
        if ($container->RRIntervals === []) {
            return null;
        }

        $hrv = new Hrv();
        $hrv->setData($container->RRIntervals);

        return $hrv;
    }

    protected function setRaceResultFor(Training $activity, ActivityDataContainer $container): void
    {
        $raceResult = $this->getRaceResultFor($container);

        if ($raceResult instanceof Raceresult) {
            $raceResult->fillFromActivity($activity);
            $activity->setRaceresult($raceResult);
        }
    }

    protected function getRaceResultFor(ActivityDataContainer $container): ?Raceresult
    {
        return null;
    }
}
