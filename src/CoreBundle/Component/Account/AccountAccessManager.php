<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Account;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\AccountAccessEvent;
use Runalyze\Bundle\CoreBundle\Security\Api\ApiTokenManager;
use Runalyze\Bundle\CoreBundle\Security\TwoFactor\TwoFactorManager;
use Runalyze\Model\Account\UserRole;
use Symfony\Component\Clock\ClockInterface;

/**
 * Changes made by administrators to the access of regular accounts, each recorded in the access audit.
 */
final readonly class AccountAccessManager
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private TwoFactorManager $twoFactorManager,
        private ApiTokenManager $apiTokenManager,
    ) {}

    public function suspend(Account $target, Account $actor): bool
    {
        return $this->change(
            $target,
            $actor,
            AccountAccessEvent::ACTION_SUSPENDED,
            static function (Account $account): bool {
                if ($account->isSuspended()) {
                    return false;
                }

                $account
                    ->setSuspended(true)
                    ->setAuthenticationVersion($account->getAuthenticationVersion() + 1);

                return true;
            }
        );
    }

    public function restore(Account $target, Account $actor): bool
    {
        return $this->change(
            $target,
            $actor,
            AccountAccessEvent::ACTION_RESTORED,
            static function (Account $account): bool {
                if (! $account->isSuspended()) {
                    return false;
                }

                $account
                    ->setSuspended(false)
                    ->setAuthenticationVersion($account->getAuthenticationVersion() + 1);

                return true;
            }
        );
    }

    /**
     * @return bool false if two-factor authentication was not enabled or the change is not allowed
     */
    public function disableTwoFactor(Account $target, Account $actor): bool
    {
        return $this->change(
            $target,
            $actor,
            AccountAccessEvent::ACTION_TWO_FACTOR_DISABLED,
            fn (Account $account): bool => $this->twoFactorManager->disable($account)
        );
    }

    /**
     * @return bool false if the account has no such token or the change is not allowed
     */
    public function revokeApiToken(Account $target, Account $actor, int $tokenId): bool
    {
        return $this->change(
            $target,
            $actor,
            AccountAccessEvent::ACTION_API_TOKEN_REVOKED,
            fn (Account $account): bool => $this->apiTokenManager->revoke($account, $tokenId)
        );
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

    /**
     * Applies the change to the locked target account and records it, if the actor may change the target.
     *
     * @param \Closure(Account): bool $change returns whether something changed
     */
    private function change(Account $target, Account $actor, string $action, \Closure $change): bool
    {
        $targetId = $target->getId();
        $actorId = $actor->getId();
        if ($targetId === null || $actorId === null || $targetId === $actorId) {
            return false;
        }

        return $this->entityManager->wrapInTransaction(
            function (EntityManagerInterface $entityManager) use ($targetId, $actorId, $action, $change): bool {
                $managedTarget = $entityManager->find(Account::class, $targetId);
                $managedActor = $entityManager->find(Account::class, $actorId);
                if (! $managedTarget instanceof Account || ! $managedActor instanceof Account) {
                    return false;
                }

                $entityManager->lock($managedTarget, LockMode::PESSIMISTIC_WRITE);
                $entityManager->refresh($managedTarget);

                if (! $this->isAdministrator($managedActor) || ! $this->isChangeable($managedTarget)) {
                    return false;
                }

                if (! $change($managedTarget)) {
                    return false;
                }

                $entityManager->persist(new AccountAccessEvent(
                    $targetId,
                    $actorId,
                    $action,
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

    private function isChangeable(Account $account): bool
    {
        return $account->getRole() === UserRole::ROLE_USER && $account->isActivated();
    }
}
