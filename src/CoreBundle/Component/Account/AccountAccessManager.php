<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Account;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\AccountAccessEvent;
use Runalyze\Model\Account\UserRole;
use Symfony\Component\Clock\ClockInterface;

final readonly class AccountAccessManager
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    public function suspend(Account $target, Account $actor): bool
    {
        return $this->changeAccess($target, $actor, true);
    }

    public function restore(Account $target, Account $actor): bool
    {
        return $this->changeAccess($target, $actor, false);
    }

    /**
     * Records that an administrator started or ended acting as another account.
     */
    public function recordAccountSwitch(Account $target, Account $actor, bool $started): void
    {
        $targetId = $target->getId();
        $actorId = $actor->getId();
        if ($targetId === null || $actorId === null) {
            throw new \LogicException('Account switches can only be recorded for stored accounts.');
        }

        $this->entityManager->persist(new AccountAccessEvent(
            $targetId,
            $actorId,
            $started ? AccountAccessEvent::ACTION_SWITCH_STARTED : AccountAccessEvent::ACTION_SWITCH_ENDED,
            $this->clock->now()->getTimestamp(),
        ));
        $this->entityManager->flush();
    }

    private function changeAccess(Account $target, Account $actor, bool $suspend): bool
    {
        $targetId = $target->getId();
        $actorId = $actor->getId();
        if ($targetId === null || $actorId === null || $targetId === $actorId) {
            return false;
        }

        return $this->entityManager->wrapInTransaction(
            function (EntityManagerInterface $entityManager) use ($targetId, $actorId, $suspend): bool {
                $managedTarget = $entityManager->find(Account::class, $targetId);
                $managedActor = $entityManager->find(Account::class, $actorId);
                if (! $managedTarget instanceof Account || ! $managedActor instanceof Account) {
                    return false;
                }

                $entityManager->lock($managedTarget, LockMode::PESSIMISTIC_WRITE);
                $entityManager->refresh($managedTarget);
                $managedTargetId = $managedTarget->getId();
                $managedActorId = $managedActor->getId();
                if ($managedTargetId === null || $managedActorId === null) {
                    return false;
                }

                if (! $this->isAdministrator($managedActor) || ! $this->canChange($managedTarget, $suspend)) {
                    return false;
                }

                $managedTarget
                    ->setSuspended($suspend)
                    ->setAuthenticationVersion($managedTarget->getAuthenticationVersion() + 1);
                $entityManager->persist(new AccountAccessEvent(
                    $managedTargetId,
                    $managedActorId,
                    $suspend ? AccountAccessEvent::ACTION_SUSPENDED : AccountAccessEvent::ACTION_RESTORED,
                    $this->clock->now()->getTimestamp(),
                ));
                $entityManager->flush();

                return true;
            }
        );
    }

    private function isAdministrator(Account $account): bool
    {
        return $account->getRole() === UserRole::ROLE_ADMIN && $account->isEnabled();
    }

    private function canChange(Account $account, bool $suspend): bool
    {
        if ($account->getRole() !== UserRole::ROLE_USER || ! $account->isActivated()) {
            return false;
        }

        return $suspend ? ! $account->isSuspended() : $account->isSuspended();
    }
}
