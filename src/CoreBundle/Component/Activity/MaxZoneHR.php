<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Entity\User;
use Runalyze\Bundle\CoreBundle\Repository\ConfRepository;
use Runalyze\Bundle\CoreBundle\Repository\UserRepository;
use Runalyze\Parser\Activity\Common\Data\ActivityDataContainer;

final class MaxZoneHR
{
    private readonly bool $import;

    public int $MaxHR = 0;

    public ?int $Time = null;

    public function __construct(
        Account $account,
        ConfRepository $confRepository
    ) {
        $conf = $confRepository->findForAccountAndKey($account, 'IMPORT_MAX_HR_USER');
        $this->import = $conf?->getValue() === 'true';
    }

    public function collect(object|string $activity, ActivityDataContainer $container): void
    {
        // used this HR if
        // 1. import is allowed by configuration (=IMPORT_MAX_HR_USER)
        // 2. it's the main sport (in normal cases 'running')
        // 3. a MaxZoneHR is in the import/FIT and its the highest of all the imported
        if ($this->import
            && method_exists($activity, 'getSport') && $activity->getSport()
                ->isMain()
            && $container->ActivityData->MaxHeartRateUser !== null
            && $container->ActivityData->MaxHeartRateUser > $this->MaxHR) {
            $timestamp = $container->Metadata->getTimestamp();
            if ($timestamp === null && $activity instanceof Training) {
                $timestamp = $activity->getTime();
            }

            if ($timestamp === null) {
                return;
            }

            $this->MaxHR = $container->ActivityData->MaxHeartRateUser;
            $this->Time = $timestamp;
        }
    }

    public function isCollected(): bool
    {
        return $this->MaxHR > 0;
    }

    public function storeIfChanged(Account $account, UserRepository $userRepository, ActivityImportReport $report): void
    {
        $timestamp = $this->Time;
        if (! $this->isCollected() || $timestamp === null) {
            return;
        }

        $oldUser = $userRepository->getLatestEntryFor($account);

        if ($oldUser instanceof User && $this->MaxHR != $oldUser->getPulseMax()) {
            $newUser = $oldUser->copyForNewEntry($timestamp);
            $newUser->setPulseMax($this->MaxHR);
            $newUser->setNotes('New max pulse is set while importing main-sports activity.');
            $userRepository->save($newUser, $account);

            $report->log('<fg=yellow>Max heart-rate of user is changed from ' . $oldUser->getPulseMax() . ' to ' . $this->MaxHR . '</>');
        }
    }
}
