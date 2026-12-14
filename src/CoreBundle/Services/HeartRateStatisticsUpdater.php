<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Repository\UserRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationUpdater;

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
