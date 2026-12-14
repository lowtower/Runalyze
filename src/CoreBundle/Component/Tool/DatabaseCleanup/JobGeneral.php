<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Tool\DatabaseCleanup;

use Doctrine\DBAL\Exception;
use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\HeartRateStatisticsUpdater;
use Runalyze\Bundle\CoreBundle\Services\LegacyCache;
use Runalyze\Bundle\CoreBundle\Services\Recalculation\RecalculationManager;
use Runalyze\Configuration;
use Symfony\Contracts\Translation\TranslatorInterface;

class JobGeneral extends Job
{
    /**
     * @param array<string, bool|string|null> $RequestData
     * @throws InvalidArgumentException if the account has no ID
     */
    public function __construct(
        array $RequestData,
        private readonly Account $account,
        TranslatorInterface $translator,
        private readonly RecalculationManager $recalculationManager,
        private readonly ConfigurationManager $configurationManager,
        private readonly EquipmentStatisticsUpdater $equipmentStatisticsUpdater,
        private readonly HeartRateStatisticsUpdater $heartRateStatisticsUpdater,
        private readonly LegacyCache $legacyCache
    ) {
        $accountId = $account->getId();
        if ($accountId === null) {
            throw new InvalidArgumentException('Cannot run database cleanup for an account without an ID.');
        }

        parent::__construct($RequestData, $accountId, $translator);
    }

    public const string INTERNALS = 'internals';

    public const string EQUIPMENT = 'equipment';

    public const string VO2MAX = 'vo2max';

    public const string VO2MAX_CORRECTOR = 'vo2maxCorrector';

    public const string ENDURANCE = 'endurance';

    public const string MAX_TRIMP = 'trimp';

    public const string CACHECLEAN = 'cacheclean';

    public function run(): void
    {
        if ($this->isRequested(self::INTERNALS)) {
            $this->recalculateInternalConstants();
        }

        if ($this->isRequested(self::EQUIPMENT)) {
            $this->recalculateEquipmentStatistics();
        }

        if ($this->isRequested(self::VO2MAX_CORRECTOR)) {
            $this->recalculateVO2maxcorrector();
        }

        if ($this->isRequested(self::VO2MAX)) {
            $this->recalculateVO2maxshape();
        }

        if ($this->isRequested(self::ENDURANCE)) {
            $this->recalculateBasicEndurance();
        }

        if ($this->isRequested(self::MAX_TRIMP)) {
            $this->recalculateMaximalPerformanceValues();
        }

        if ($this->isRequested(self::CACHECLEAN)) {
            $this->clearCache();
        }
    }

    protected function recalculateInternalConstants(): void
    {
        $this->recalculationManager->scheduleStartTimeCalculation($this->account);
        $this->recalculationManager->runScheduledTasks();

        $this->heartRateStatisticsUpdater->recalculate($this->account);
        $data = $this->configurationManager->getList($this->account)->getData();

        Configuration::Data($this->translator)->setValues([
            'START_TIME' => (string) $data->getStartTime(),
            'HF_MAX' => (string) $data->getMaximalHeartRate(),
            'HF_REST' => (string) $data->getRestingHeartRate(),
        ]);

        $this->addMessage($this->translator->trans('Internal constants have been refreshed.'));
    }

    protected function recalculateEquipmentStatistics(): void
    {
        try {
            $num = $this->equipmentStatisticsUpdater->recalculate($this->AccountId);
        } catch (Exception) {
            $this->addMessage($this->translator->trans('There was a problem while recalculating your equipment statistics'));

            return;
        }

        $this->addMessage(sprintf($this->translator->trans('Statistics have been recalculated for all <strong>%s</strong> pieces of equipment.'), $num));
    }

    protected function recalculateVO2maxshape(): void
    {
        $oldValue = $this->configurationManager->getList($this->account)->getData()->getVO2maxShape();
        $this->recalculationManager->scheduleVO2maxShapeCalculation($this->account);
        $this->recalculationManager->runScheduledTasks();

        $newValue = $this->configurationManager->getList($this->account)->getData()->getVO2maxShape();

        $this->addSuccessMessage($this->translator->trans('VO<sub>2</sub>max shape'), number_format($oldValue, 1), number_format($newValue, 1));
    }

    protected function recalculateVO2maxcorrector(): void
    {
        $oldValue = $this->configurationManager->getList($this->account)->getData()->getVO2maxCorrectionFactor();
        $this->recalculationManager->scheduleEffectiveVO2maxCorrectionFactorCalculation($this->account);
        $this->recalculationManager->runScheduledTasks();

        $newValue = $this->configurationManager->getList($this->account)->getData()->getVO2maxCorrectionFactor();

        $this->addSuccessMessage($this->translator->trans('VO<sub>2</sub>max corrector'), number_format($oldValue, 4), number_format($newValue, 4));
    }

    protected function recalculateBasicEndurance(): void
    {
        $oldValue = $this->configurationManager->getList($this->account)->getData()->getMarathonShape();
        $this->recalculationManager->scheduleMarathonShapeCalculation($this->account);
        $this->recalculationManager->runScheduledTasks();

        $newValue = $this->configurationManager->getList($this->account)->getData()->getMarathonShape();

        $this->addSuccessMessage($this->translator->trans('Marathon shape'), $oldValue, $newValue);
    }

    protected function recalculateMaximalPerformanceValues(): void
    {
        $data = $this->configurationManager->getList($this->account)->getData();

        $oldCTL = $data->getMaximalCtl();
        $oldATL = $data->getMaximalAtl();
        $oldTRIMP = $data->getMaximalTrimp();

        $this->recalculationManager->scheduleTrimpMaximaCalculation($this->account);
        $this->recalculationManager->runScheduledTasks();

        $data = $this->configurationManager->getList($this->account)->getData();
        $newCTL = $data->getMaximalCtl();
        $newATL = $data->getMaximalAtl();
        $newTRIMP = $data->getMaximalTrimp();

        $this->addSuccessMessage($this->translator->trans('Maximal CTL'), $oldCTL, $newCTL);
        $this->addSuccessMessage($this->translator->trans('Maximal ATL'), $oldATL, $newATL);
        $this->addSuccessMessage($this->translator->trans('Maximal TRIMP'), $oldTRIMP, $newTRIMP);
    }

    protected function clearCache(): void
    {
        $this->legacyCache->clearAccount($this->AccountId);

        $this->addMessage($this->translator->trans('Your personal cache has been cleared.'));
    }
}
