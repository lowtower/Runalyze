<?php

namespace Runalyze\Bundle\CoreBundle\Services\Recalculation;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Repository\RaceresultRepository;
use Runalyze\Bundle\CoreBundle\Repository\TrainingRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationUpdater;
use Runalyze\Bundle\CoreBundle\Services\Recalculation\Task\MarathonShapeCalculation;
use Runalyze\Bundle\CoreBundle\Services\Recalculation\Task\StartTimeCalculation;
use Runalyze\Bundle\CoreBundle\Services\Recalculation\Task\TrimpMaximaCalculation;
use Runalyze\Bundle\CoreBundle\Services\Recalculation\Task\VO2maxCorrectionFactorCalculation;
use Runalyze\Bundle\CoreBundle\Services\Recalculation\Task\VO2maxShapeCalculation;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Lazy;
use Symfony\Contracts\Service\ResetInterface;

#[Lazy]
class RecalculationManager implements ResetInterface
{
    protected RecalculationTaskCollection $Tasks;

    /**
     * @var array<int|string, array<class-string<RecalculationTaskInterface>, int>>
     */
    protected array $AccountRelatedTaskNames = [];

    /**
     * @var array<int|string, int> [accountId => startTime]
     */
    protected array $CurrentStartTimes = [];

    public function __construct(
        protected ConfigurationManager $ConfigurationManager,
        protected ConfigurationUpdater $ConfigurationUpdater,
        protected TrainingRepository $TrainingRepository,
        protected RaceresultRepository $RaceResultRepository,
        private readonly ClockInterface $clock
    ) {
        $this->Tasks = new RecalculationTaskCollection();
    }

    public function getNumberOfScheduledTasksFor(Account $account): int
    {
        $accountId = $account->getId() ?? '';
        if (! isset($this->AccountRelatedTaskNames[$accountId])) {
            return 0;
        }

        return count($this->AccountRelatedTaskNames[$accountId]);
    }

    public function addStartTimeCheck(Account $account, int $timestamp, bool $isRemoved): void
    {
        if ($timestamp === 0) {
            return;
        }

        $currentStartTime = $this->getCurrentStartTime($account);

        if ($isRemoved) {
            if ($timestamp <= $currentStartTime) {
                $this->scheduleStartTimeCalculation($account, true);
            }
        } else {
            if ($timestamp < $currentStartTime) {
                $task = $this->scheduleStartTimeCalculation($account, false);
                $task->setNewStartTime($timestamp);
            }
        }
    }

    protected function getCurrentStartTime(Account $account): int
    {
        $accountId = $account->getId() ?? '';
        if (! isset($this->CurrentStartTimes[$accountId])) {
            $this->CurrentStartTimes[$accountId] = $this->ConfigurationManager->getList($account)->getData()->getStartTime();

            if ($this->CurrentStartTimes[$accountId] == 0) {
                $this->CurrentStartTimes[$accountId] = PHP_INT_MAX;
            }
        }

        return $this->CurrentStartTimes[$accountId];
    }

    public function scheduleStartTimeCalculation(Account $account, bool $forceRecalculation = true): StartTimeCalculation
    {
        if (! $this->isTaskScheduled($account, StartTimeCalculation::class)) {
            $task = new StartTimeCalculation($this->TrainingRepository, $this->ConfigurationUpdater);
            $this->scheduleTaskForAccount($account, $task);
        } else {
            /** @var StartTimeCalculation $task */
            $task = $this->Tasks->offsetGet($this->AccountRelatedTaskNames[$account->getId() ?? ''][StartTimeCalculation::class]);
        }

        if ($forceRecalculation) {
            $task->forceRecalculation();
        }

        return $task;
    }

    public function scheduleEffectiveVO2maxCorrectionFactorCalculation(Account $account): void
    {
        if (! $this->isTaskScheduled($account, VO2maxCorrectionFactorCalculation::class)) {
            $task = new VO2maxCorrectionFactorCalculation($this->RaceResultRepository, $this->ConfigurationManager, $this->ConfigurationUpdater);
            $this->scheduleTaskForAccount($account, $task);
        }
    }

    public function scheduleEffectiveVO2maxShapeCalculation(Account $account): void
    {
        $this->scheduleVO2maxShapeCalculation($account);
        $this->scheduleMarathonShapeCalculation($account);
    }

    public function scheduleVO2maxShapeCalculation(Account $account): void
    {
        if (! $this->isTaskScheduled($account, VO2maxShapeCalculation::class)) {
            $task = new VO2maxShapeCalculation($this->TrainingRepository, $this->ConfigurationManager, $this->ConfigurationUpdater, $this->clock);
            $this->scheduleTaskForAccount($account, $task);
        }
    }

    public function scheduleMarathonShapeCalculation(Account $account): void
    {
        if (! $this->isTaskScheduled($account, MarathonShapeCalculation::class)) {
            $task = new MarathonShapeCalculation($this->TrainingRepository, $this->ConfigurationManager, $this->ConfigurationUpdater, $this->clock);
            $this->scheduleTaskForAccount($account, $task);
        }
    }

    public function scheduleTrimpMaximaCalculation(Account $account): void
    {
        if (! $this->isTaskScheduled($account, TrimpMaximaCalculation::class)) {
            $task = new TrimpMaximaCalculation($this->TrainingRepository, $this->ConfigurationManager, $this->ConfigurationUpdater, $this->clock);
            $this->scheduleTaskForAccount($account, $task);
        }
    }

    public function isTaskScheduled(Account $account, string $taskName): bool
    {
        $accountId = $account->getId() ?? '';

        $this->AccountRelatedTaskNames[$accountId] ??= [];

        return isset($this->AccountRelatedTaskNames[$accountId][$taskName]);
    }

    protected function scheduleTaskForAccount(Account $account, RecalculationTaskInterface $task): void
    {
        $accountId = $account->getId() ?? '';
        $taskName = $task::class;

        $task->setAccount($account);

        $this->AccountRelatedTaskNames[$accountId][$taskName] = $this->Tasks->addTask($task);
    }

    public function runScheduledTasks(): void
    {
        try {
            $this->Tasks->runAllTasks();
        } finally {
            $this->reset();
        }
    }

    public function reset(): void
    {
        $this->Tasks->clear();

        $this->AccountRelatedTaskNames = [];
        $this->CurrentStartTimes = [];
    }
}
