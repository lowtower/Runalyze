<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\EntityListener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\Persistence\Event\LifecycleEventArgs;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\User;
use Runalyze\Bundle\CoreBundle\Repository\UserRepository;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationUpdater;

#[AsEntityListener(event: 'postPersist', lazy: true, entity: User::class)]
#[AsEntityListener(event: 'postUpdate', lazy: true, entity: User::class)]
#[AsEntityListener(event: 'postRemove', lazy: true, entity: User::class)]
class UserListener
{
    public function __construct(
        protected ConfigurationUpdater $ConfigurationUpdater,
        protected UserRepository $UserRepository
    ) {}

    public function postPersist(User $user, PostPersistEventArgs $args): void
    {
        $this->updateHeartRateStatsInDataConfiguration($args, $user->getAccount());
    }

    public function postUpdate(User $user, PostUpdateEventArgs $args): void
    {
        $this->updateHeartRateStatsInDataConfiguration($args, $user->getAccount());
    }

    public function postRemove(User $user, PostRemoveEventArgs $args): void
    {
        $this->updateHeartRateStatsInDataConfiguration($args, $user->getAccount());
    }

    /**
     * @param LifecycleEventArgs<EntityManagerInterface> $args
     */
    protected function updateHeartRateStatsInDataConfiguration(LifecycleEventArgs $args, Account $account): void
    {
        $em = $args->getObjectManager();

        if ($em->getUnitOfWork()->isScheduledForDelete($account)) {
            return;
        }

        $restingHeartRate = $this->UserRepository->getCurrentRestingHeartRate($account) ?: 60;
        $maximalHeartRate = $this->UserRepository->getCurrentMaximalHeartRate($account) ?: 200;

        $this->ConfigurationUpdater->updateRestingHeartRate($account, $restingHeartRate);
        $this->ConfigurationUpdater->updateMaximalHeartRate($account, $maximalHeartRate);
    }
}
