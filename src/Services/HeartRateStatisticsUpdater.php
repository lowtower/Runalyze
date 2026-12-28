<?php

declare(strict_types=1);

namespace App\Services;

use App\Entity\Account;
use App\Repository\UserRepository;
use App\Services\Configuration\ConfigurationUpdater;

final readonly class HeartRateStatisticsUpdater
{
    public function __construct(
        private UserRepository $userRepository,
        private ConfigurationUpdater $configurationUpdater
    ) {}

    public function recalculate(Account $account): void
    {
        $restingHeartRate = $this->userRepository->getCurrentRestingHeartRate($account) ?: 60;
        $maximalHeartRate = $this->userRepository->getCurrentMaximalHeartRate($account) ?: 200;

        $this->configurationUpdater->updateRestingHeartRate($account, $restingHeartRate);
        $this->configurationUpdater->updateMaximalHeartRate($account, $maximalHeartRate);
    }
}
