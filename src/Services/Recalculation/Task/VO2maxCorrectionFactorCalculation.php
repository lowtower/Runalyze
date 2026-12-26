<?php

declare(strict_types=1);

namespace App\Services\Recalculation\Task;

use App\Entity\Account;
use App\Repository\RaceresultRepository;
use App\Services\Configuration\ConfigurationManager;
use App\Services\Configuration\ConfigurationUpdater;
use App\Services\Recalculation\RecalculationTaskInterface;

class VO2maxCorrectionFactorCalculation implements RecalculationTaskInterface
{
    use AccountAwareTaskTrait;

    public function __construct(
        protected RaceresultRepository $RaceResultRepository,
        protected ConfigurationManager $ConfigurationManager,
        protected ConfigurationUpdater $ConfigurationUpdater
    ) {}

    public function run(): void
    {
        if (! $this->Account instanceof Account) {
            return;
        }

        $configList = $this->ConfigurationManager->getList($this->Account);
        $factor = $this->RaceResultRepository->getEffectiveVO2maxCorrectionFactor(
            $this->Account,
            $configList->getGeneral()
                ->getRunningSport()
        );

        $this->ConfigurationUpdater->updateVO2maxCorrectionFactor($this->Account, $factor);
    }

    public function getOrder(): int
    {
        return 2;
    }
}
