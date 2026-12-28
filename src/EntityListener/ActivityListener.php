<?php

namespace App\EntityListener;

use App\Component\Account\AccountLocalDate;
use App\Component\Date\LocalTime;
use App\Entity\Account;
use App\Entity\Sport;
use App\Entity\Training;
use App\Entity\Type;
use App\Repository\EquipmentRepository;
use App\Repository\SportRepository;
use App\Services\Activity\HeartRateEnergyModelFactory;
use App\Services\Configuration\ConfigurationManager;
use App\Services\Import\TimezoneLookup;
use App\Services\Recalculation\RecalculationManager;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use LogicException;
use Symfony\Component\Clock\ClockInterface;

#[AsEntityListener(event: 'prePersist', lazy: true, entity: Training::class)]
#[AsEntityListener(event: 'postPersist', lazy: true, entity: Training::class)]
#[AsEntityListener(event: 'preUpdate', lazy: true, entity: Training::class)]
#[AsEntityListener(event: 'postRemove', lazy: true, entity: Training::class)]
class ActivityListener
{
    public function __construct(
        protected RecalculationManager $RecalculationManager,
        protected ConfigurationManager $ConfigurationManager,
        protected SportRepository $SportRepository,
        protected EquipmentRepository $EquipmentRepository,
        protected TimezoneLookup $TimezoneLookup,
        private readonly ClockInterface $clock,
        private readonly HeartRateEnergyModelFactory $heartRateEnergyModelFactory
    ) {
        $this->TimezoneLookup->silentExceptions();
    }

    protected function getNumberOfDaysToConsiderForEffectiveVO2maxShape(Account $account): int
    {
        return $this->ConfigurationManager->getList($account)
            ->getVO2max()
            ->getNumberOfDaysToConsider();
    }

    protected function getNumberOfDaysToConsiderForMarathonShape(Account $account): int
    {
        return $this->ConfigurationManager->getList($account)
            ->getBasicEndurance()
            ->getDaysToConsider();
    }

    public function prePersist(Training $activity): void
    {
        $activity->setCreated($this->clock->now()->getTimestamp());
        $this->setActivityIdIfEmpty($activity);
        $this->checkRelatedEntitiesForConsistency($activity);
        $this->removeWeatherIfInside($activity);
        $this->calculateEnergyConsumptionIfEmpty($activity);
        $this->calculateTrimp($activity);
        $this->calculateVO2max($activity);
        $this->calculatePower($activity);
        $this->calculateClimbScore($activity);
        $this->calculateValuesForSwimming($activity);
        $this->guessTimezoneBasedOnCoordinates($activity);
        $this->calculateIfActivityWasAtNight($activity);
    }

    public function postPersist(Training $activity): void
    {
        $this->addStatisticsToEquipment($activity);
        $this->scheduleRunningRelatedRecalculationsIfRequired($activity);
        $this->addStartTimeCheck($activity->getAccount(), $activity->getTime(), false);
    }

    public function preUpdate(Training $activity, PreUpdateEventArgs $args): void
    {
        $activity->setEdited($this->clock->now()->getTimestamp());
        $this->checkRelatedEntitiesForConsistency($activity, $args);

        if ($args->hasChangedField('sport')) {
            $this->removeWeatherIfInside($activity);
            $this->calculatePower($activity);
        }

        if ($this->updateRequiresTrimpCalculation($activity, $args)) {
            $this->calculateTrimp($activity);
        }

        if ($this->updateRequiresVO2maxCalculation($activity, $args)) {
            $this->calculateVO2max($activity);
        }

        if ($args->hasChangedField('time') || $args->hasChangedField('s') || $args->hasChangedField('timezoneOffset')) {
            $this->calculateIfActivityWasAtNight($activity);
        }

        $this->recomputeOwnChangeSet($activity, $args);
        $this->scheduleRunningRelatedRecalculationsIfRequiredForUpdate($activity, $args);

        if ($args->hasChangedField('time')) {
            if ($args->getOldValue('time') < $args->getNewValue('time')) {
                $this->addStartTimeCheck($activity->getAccount(), $args->getOldValue('time'), true);
            } else {
                $this->addStartTimeCheck($activity->getAccount(), $args->getNewValue('time'), false);
            }
        }
    }

    public function postRemove(Training $activity): void
    {
        $this->removeStatisticsFromEquipment($activity);

        $this->scheduleRunningRelatedRecalculationsIfRequired($activity);

        $this->addStartTimeCheck($activity->getAccount(), $activity->getTime(), true);
    }

    protected function setActivityIdIfEmpty(Training $activity): void
    {
        $activity->getAdapter()
            ->setActivityIdIfEmpty();
    }

    protected function checkRelatedEntitiesForConsistency(Training $activity, ?PreUpdateEventArgs $args = null): void
    {
        if (! $args instanceof PreUpdateEventArgs || $args->hasChangedField('sport')) {
            $this->setSportIfEmpty($activity);
        }

        if (! $args instanceof PreUpdateEventArgs || $args->hasChangedField('sport') || $args->hasChangedField('type')) {
            $this->removeTypeIfInvalidForSport($activity);
        }
    }

    protected function setSportIfEmpty(Training $activity): void
    {
        if (! $activity->hasSport()) {
            /** @var Sport $mainSport */
            $mainSport = $this->SportRepository->findThisOrAny(
                $this->ConfigurationManager->getList($activity->getAccount())
                    ->getGeneral()
                    ->getMainSport(),
                $activity->getAccount()
            );
            $activity->setSport($mainSport);
        }
    }

    protected function removeTypeIfInvalidForSport(Training $activity): void
    {
        if ($activity->getType() instanceof Type && $activity->getType()->getSport()->getId() != $activity->getSport()->getId()) {
            $activity->setType();
        }
    }

    public function removeWeatherIfInside(Training $activity): void
    {
        if (! $activity->getSport()->getOutside()) {
            $activity->getAdapter()
                ->removeWeather();
        }
    }

    protected function calculateEnergyConsumptionIfEmpty(Training $activity): void
    {
        $adapter = $activity->getAdapter();
        $requiresModel = $adapter->isEnergyConsumptionEmpty() && $activity->getPulseAvg() > 0;

        $adapter->calculateEnergyConsumptionIfEmpty(
            $requiresModel ? $this->heartRateEnergyModelFactory->createFor($activity) : null
        );
    }

    protected function calculateTrimp(Training $activity): void
    {
        $dataConfiguration = $this->ConfigurationManager->getList($activity->getAccount())
            ->getData();

        $activity->getAdapter()
            ->calculateTrimp(
                $activity->getAccount()
                    ->getGender(),
                $dataConfiguration->getMaximalHeartRate(),
                $dataConfiguration->getRestingHeartRate()
            );
    }

    protected function calculateVO2max(Training $activity): void
    {
        if (! $activity->getAdapter()->isRunning()) {
            $activity->getAdapter()
                ->removeEffectiveVO2max();

            return;
        }

        $configuration = $this->ConfigurationManager->getList($activity->getAccount());
        $dataConfiguration = $configuration->getData();
        $vo2maxConfiguration = $configuration->getVO2max();

        $activity->getAdapter()
            ->calculateEffectiveVO2max(
                $dataConfiguration->getMaximalHeartRate(),
                $vo2maxConfiguration->getAdditionalDistancePerPositiveElevation(),
                $vo2maxConfiguration->getAdditionalDistancePerNegativeElevation()
            );
    }

    protected function calculatePower(Training $activity): void
    {
        $activity->getAdapter()
            ->calculatePower();
    }

    protected function calculateIfActivityWasAtNight(Training $activity): void
    {
        $activity->getAdapter()
            ->calculateIfActivityWasAtNight();
    }

    protected function calculateClimbScore(Training $activity): void
    {
        $activity->getAdapter()
            ->calculateClimbScore();
    }

    protected function calculateValuesForSwimming(Training $activity): void
    {
        $activity->getAdapter()
            ->calculateValuesForSwimming();
    }

    protected function guessTimezoneBasedOnCoordinates(Training $activity): void
    {
        $activity->getAdapter()
            ->guessTimezoneBasedOnCoordinates($this->TimezoneLookup);
    }

    protected function addStartTimeCheck(Account $account, int $timestamp, bool $isRemoved): void
    {
        $this->RecalculationManager->addStartTimeCheck($account, $timestamp, $isRemoved);
    }

    protected function scheduleRunningRelatedRecalculationsIfRequired(Training $activity): void
    {
        if ($activity->getAdapter()->isRunning()) {
            $now = $this->localNow($activity);

            if ($activity->getAdapter()->isRelevantForCurrentEffectiveVO2maxShape($this->getNumberOfDaysToConsiderForEffectiveVO2maxShape($activity->getAccount()), $now)) {
                $this->RecalculationManager->scheduleEffectiveVO2maxShapeCalculation($activity->getAccount());
            }

            if ($activity->getAdapter()->isRelevantForCurrentMarathonShape($this->getNumberOfDaysToConsiderForMarathonShape($activity->getAccount()), $now)) {
                $this->RecalculationManager->scheduleMarathonShapeCalculation($activity->getAccount());
            }
        }
    }

    protected function scheduleRunningRelatedRecalculationsIfRequiredForUpdate(Training $activity, PreUpdateEventArgs $args): void
    {
        if ($this->updateRequiresEffectiveVO2maxShapeCalculation($activity, $args)) {
            $this->RecalculationManager->scheduleEffectiveVO2maxShapeCalculation($activity->getAccount());
        }

        if ($this->updateRequiresMarathonShapeCalculation($activity, $args)) {
            $this->RecalculationManager->scheduleMarathonShapeCalculation($activity->getAccount());
        }

        if ($this->updateRequiresEffectiveVO2maxCorrectionFactorCalculation($activity, $args)) {
            $this->RecalculationManager->scheduleEffectiveVO2maxCorrectionFactorCalculation($activity->getAccount());
        }
    }

    protected function updateRequiresEffectiveVO2maxShapeCalculation(Training $activity, PreUpdateEventArgs $args): bool
    {
        $days = $this->getNumberOfDaysToConsiderForEffectiveVO2maxShape($activity->getAccount());

        return (
            (
                $args->hasChangedField('useVO2max')
                || $args->hasChangedField('vo2max')
                || $args->hasChangedField('vo2maxWithElevation')
            ) && (
                $activity->getAdapter()
                    ->isNotOlderThanXDays($days, $this->localNow($activity))
                || $this->timestampEnteredOrLeftPeriodOfLastXDays($activity, $days, $args)
            )
        ) || (
            $this->timestampEnteredOrLeftPeriodOfLastXDays($activity, $days, $args) && (
                $activity->getUseVO2max()
                && $activity->getVO2max() > 0.0
            )
        );
    }

    protected function updateRequiresMarathonShapeCalculation(Training $activity, PreUpdateEventArgs $args): bool
    {
        $daysToConsider = $this->getNumberOfDaysToConsiderForMarathonShape($activity->getAccount());

        return (
            $activity->getAdapter()
                ->isRunning() && (
                    $args->hasChangedField('distance')
                || $this->timestampEnteredOrLeftPeriodOfLastXDays($activity, $daysToConsider, $args)
                )
        ) || (
            $args->hasChangedField('sport')
            && $activity->getAdapter()
                ->isNotOlderThanXDays($daysToConsider, $this->localNow($activity))
        );
    }

    protected function updateRequiresEffectiveVO2maxCorrectionFactorCalculation(Training $activity, PreUpdateEventArgs $args): bool
    {
        return
            $activity->hasRaceresult()
            && $args->hasChangedField('vo2max')
            || $args->hasChangedField('vo2maxByTime')
        ;
    }

    protected function updateRequiresTrimpCalculation(Training $activity, PreUpdateEventArgs $args): bool
    {
        return
            ! ($activity->getTrackdata()?->hasHeartrate() ?? false) && (
                $args->hasChangedField('pulseAvg')
                || $args->hasChangedField('s')
                || (
                    $activity->getPulseAvg() === null && (
                        $args->hasChangedField('sport')
                        || $args->hasChangedField('type')
                    )
                )
            )
        ;
    }

    protected function updateRequiresVO2maxCalculation(Training $activity, PreUpdateEventArgs $args): bool
    {
        return (
            $activity->getAdapter()
                ->isRunning() && (
                    $args->hasChangedField('pulseAvg')
                || $args->hasChangedField('s')
                || $args->hasChangedField('distance')
                )
        ) || (
            $args->hasChangedField('sport')
        );
    }

    private function localNow(Training $activity): DateTimeImmutable
    {
        return AccountLocalDate::localTimeFromInstant($activity->getAccount(), $this->clock->now());
    }

    protected function timestampEnteredOrLeftPeriodOfLastXDays(Training $activity, int $numberOfDays, PreUpdateEventArgs $args): bool
    {
        if (! $args->hasChangedField('time')) {
            return false;
        }

        $now = $this->localNow($activity);
        $ageOfOldDate = new LocalTime($args->getOldValue('time'))->diff($now, true)
            ->days;
        $ageOfNewDate = new LocalTime($args->getNewValue('time'))->diff($now, true)
            ->days;

        return
            ($ageOfOldDate <= $numberOfDays && $ageOfNewDate > $numberOfDays)
            || ($ageOfOldDate > $numberOfDays && $ageOfNewDate <= $numberOfDays)
        ;
    }

    protected function addStatisticsToEquipment(Training $activity): void
    {
        $this->EquipmentRepository->updateEquipment(
            $activity->getEquipment()
                ->toArray(),
            (int) $activity->getS(),
            $activity->getDistance()
        );
    }

    protected function removeStatisticsFromEquipment(Training $activity): void
    {
        $this->EquipmentRepository->updateEquipment(
            $activity->getEquipment()
                ->toArray(),
            -1 * (int) $activity->getS(),
            -1 * $activity->getDistance()
        );
    }

    /**
     * @throws LogicException
     */
    protected function recomputeOwnChangeSet(Training $activity, PreUpdateEventArgs $args): void
    {
        $objectManager = $args->getObjectManager();

        if (! $objectManager instanceof EntityManagerInterface) {
            throw new LogicException('Expected Doctrine ORM EntityManagerInterface.');
        }

        $metaData = $objectManager->getClassMetadata(Training::class);
        $unitOfWork = $objectManager->getUnitOfWork();
        $unitOfWork->recomputeSingleEntityChangeSet($metaData, $activity);
    }
}
