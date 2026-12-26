<?php

declare(strict_types=1);

namespace App\Services\Recalculation\Task;

use App\Entity\Account;
use App\Repository\TrainingRepository;
use App\Services\Configuration\ConfigurationUpdater;
use App\Services\Recalculation\RecalculationTaskInterface;

class StartTimeCalculation implements RecalculationTaskInterface
{
    use AccountAwareTaskTrait;

    protected bool $ForceRecalculation = false;

    protected ?int $NewStartTime = null;

    public function __construct(
        protected TrainingRepository $TrainingRepository,
        protected ConfigurationUpdater $ConfigurationUpdater
    ) {}

    public function forceRecalculation(): void
    {
        $this->ForceRecalculation = true;
    }

    public function setNewStartTime(int $timestamp): void
    {
        if ($this->NewStartTime === null || $timestamp < $this->NewStartTime) {
            $this->NewStartTime = $timestamp;
        }
    }

    public function run(): void
    {
        if (! $this->Account instanceof Account) {
            return;
        }

        if ($this->ForceRecalculation || $this->NewStartTime === null) {
            $this->NewStartTime = $this->TrainingRepository->getStartTime($this->Account);
        }

        $this->ConfigurationUpdater->updateStartTime($this->Account, $this->NewStartTime ?? 0);
    }

    public function getOrder(): int
    {
        return 1;
    }
}
