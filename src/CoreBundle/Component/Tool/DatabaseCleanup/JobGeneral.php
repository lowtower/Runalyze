<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Tool\DatabaseCleanup;

use Runalyze\Calculation\BasicEndurance;
use Runalyze\Configuration;
use Runalyze\Model\Equipment;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

class JobGeneral extends Job
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        array $RequestData,
        \PDO $PDO,
        int $AccountId,
        string $DatabasePrefix,
        int $RunningSportId,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($RequestData, $PDO, $AccountId, $DatabasePrefix, $RunningSportId, $translator);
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
        \Helper::recalculateStartTime($this->translator);
        \Helper::recalculateHFmaxAndHFrest($this->translator);

        $this->addMessage($this->translator->trans('Internal constants have been refreshed.'));
    }

    protected function recalculateEquipmentStatistics(): void
    {
        $Updater = new Equipment\StatisticsUpdater($this->PDO, $this->AccountId, $this->DatabasePrefix);
        $num = $Updater->run();

        if ($num === false) {
            $this->addMessage($this->translator->trans('There was a problem while recalculating your equipment statistics'));
        } else {
            $this->addMessage(sprintf($this->translator->trans('Statistics have been recalculated for all <strong>%s</strong> pieces of equipment.'), $num));
        }
    }

    protected function recalculateVO2maxshape(): void
    {
        $oldValue = Configuration::Data($this->translator)->vo2maxShape();
        $newValue = Configuration::Data($this->translator)->recalculateVO2maxShape();

        $this->addSuccessMessage($this->translator->trans('VO<sub>2</sub>max shape'), number_format($oldValue, 1), number_format($newValue, 1));
    }

    protected function recalculateVO2maxcorrector(): void
    {
        $oldValue = Configuration::Data($this->translator)->vo2maxCorrector();
        $newValue = Configuration::Data($this->translator)->recalculateVO2maxCorrector();

        $this->addSuccessMessage($this->translator->trans('VO<sub>2</sub>max corrector'), number_format($oldValue, 4), number_format($newValue, 4));
    }

    protected function recalculateBasicEndurance(): void
    {
        $oldValue = Configuration::Data($this->translator)->basicEndurance();
        BasicEndurance::recalculateValue($this->translator);
        $newValue = Configuration::Data($this->translator)->basicEndurance();

        $this->addSuccessMessage($this->translator->trans('Marathon shape'), $oldValue, $newValue);
    }

    protected function recalculateMaximalPerformanceValues(): void
    {
        $Data = Configuration::Data($this->translator);

        $oldCTL = $Data->maxCTL();
        $oldATL = $Data->maxATL();
        $oldTRIMP = $Data->maxTrimp();

        $Data->recalculateMaxValues();

        $newCTL = $Data->maxCTL();
        $newATL = $Data->maxATL();
        $newTRIMP = $Data->maxTrimp();

        $this->addSuccessMessage($this->translator->trans('Maximal CTL'), $oldCTL, $newCTL);
        $this->addSuccessMessage($this->translator->trans('Maximal ATL'), $oldATL, $newATL);
        $this->addSuccessMessage($this->translator->trans('Maximal TRIMP'), $oldTRIMP, $newTRIMP);
    }

    protected function clearCache(): void
    {
        \Cache::clean();

        $this->addMessage($this->translator->trans('Your personal cache has been cleared.'));
    }
}
