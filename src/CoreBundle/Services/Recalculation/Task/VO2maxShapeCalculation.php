<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Recalculation\Task;

use Runalyze\Bundle\CoreBundle\Component\Account\AccountLocalDate;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationUpdater;
use Runalyze\Bundle\CoreBundle\Services\Recalculation\RecalculationTaskInterface;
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
