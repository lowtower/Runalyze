<?php

declare(strict_types=1);

namespace App\Services\Recalculation\Task;

use App\Component\Account\AccountLocalDate;
use App\Entity\Account;
use App\Repository\TrainingRepository;
use App\Services\Configuration\ConfigurationManager;
use App\Services\Configuration\ConfigurationUpdater;
use App\Services\Recalculation\RecalculationTaskInterface;
use Symfony\Component\Clock\ClockInterface;

class VO2maxShapeCalculation implements RecalculationTaskInterface
{
    use AccountAwareTaskTrait;

    public function __construct(
        protected TrainingRepository $TrainingRepository,
        protected ConfigurationManager $ConfigurationManager,
        protected ConfigurationUpdater $ConfigurationUpdater,
        private readonly ClockInterface $clock
    ) {}

    public function run(): void
    {
        if (! $this->Account instanceof Account) {
            return;
        }

        $configList = $this->ConfigurationManager->getList($this->Account);
        $timestamp = AccountLocalDate::fromInstant($this->Account, $this->clock->now())->setTime(23, 59, 59)->getTimestamp();
        $shape = $this->TrainingRepository->calculateVO2maxShape(
            $this->Account,
            $configList->getVO2max(),
            $configList->getGeneral()
                ->getRunningSport(),
            $timestamp
        );

        $this->ConfigurationUpdater->updateVO2maxShape($this->Account, $shape * $configList->getVO2maxCorrectionFactor());
    }

    public function getOrder(): int
    {
        return 3;
    }
}
