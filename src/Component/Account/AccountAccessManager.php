<?php

declare(strict_types=1);

namespace App\Component\Account;

use App\Entity\Account;
use App\Entity\AccountAccessEvent;
use App\Security\Api\ApiTokenManager;
use App\Security\TwoFactor\TwoFactorManager;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Changes to account access and roles by administrators and server operators, recorded in the access audit.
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
            $this->isRegularAccount(...),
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
            $this->isRegularAccount(...),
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
            $this->isRegularAccount(...),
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
            $this->isRegularAccount(...),
            fn (Account $account): bool => $this->apiTokenManager->revoke($account, $tokenId)
        );
    }

    /**
     * @return bool false if the account cannot become an administrator or already is one
     */
    public function promote(Account $target, Account $actor): bool
    {
        return $this->change(
            $target,
            $actor,
            AccountAccessEvent::ACTION_PROMOTED,
            $this->canPromote(...),
            $this->grantAdministratorRights(...)
        );
    }

    /**
     * Server operators may recover access without an existing administrator.
     * An already enabled administrator is a successful no-op.
     */
    public function promoteForOperator(Account $target): bool
    {
        return $this->change(
            $target,
            null,
            AccountAccessEvent::ACTION_PROMOTED,
            fn (Account $account): bool => $this->canPromote($account) || $this->isAdministrator($account),
            $this->grantAdministratorRights(...),
            unchangedIsSuccess: true
        );
    }

    /**
     * Server operators may recover any account, including administrators.
     * This does not change the account's role or suspension state.
     */
    public function disableTwoFactorForOperator(Account $target): bool
    {
        return $this->change(
            $target,
            null,
            AccountAccessEvent::ACTION_TWO_FACTOR_DISABLED,
            static fn (): bool => true,
            fn (Account $account): bool => $this->twoFactorManager->disable($account)
        );
    }

    /**
     * The acting administrator keeps the rights, so at least one administrator always remains.
     *
     * @return bool false if the account is no administrator
     */
    public function demote(Account $target, Account $actor): bool
    {
        return $this->change(
            $target,
            $actor,
            AccountAccessEvent::ACTION_DEMOTED,
            static fn (Account $account): bool => $account->getRole() === UserRole::Admin,
            static function (Account $account): bool {
                $account->setRole(UserRole::User);

                return true;
            }
        );
    }

    /**
     * Deletes the account and its data in the database, but not its files.
     *
     * @return bool false if the account is an administrator or already deleted
     */
    public function delete(Account $target, Account $actor): bool
    {
        return $this->change(
            $target,
            $actor,
            AccountAccessEvent::ACTION_DELETED,
            static fn (Account $account): bool => $account->getRole() === UserRole::User,
            function (Account $account): bool {
                $this->entityManager->remove($account);

                return true;
            }
        );
    }

    /**
     * Records that an administrator started or ended acting as another account.
     */
    public function recordAccountSwitch(Account $target, Account $actor, bool $started): void
    {
        $this->record($target, $actor, $started ? AccountAccessEvent::ACTION_SWITCH_STARTED : AccountAccessEvent::ACTION_SWITCH_ENDED);
    }

    /**
     * Records that an administrator sent the activation link of an account again.
     */
    public function recordActivationMail(Account $target, Account $actor): void
    {
        $this->record($target, $actor, AccountAccessEvent::ACTION_ACTIVATION_RESENT);
    }

    private function record(Account $target, Account $actor, string $action): void
    {
        $targetId = $target->getId();
        $actorId = $actor->getId();
        if ($targetId === null || $actorId === null) {
            throw new \LogicException('Access events can only be recorded for stored accounts.');
        }

        $this->entityManager->persist(new AccountAccessEvent(
            $targetId,
            $actorId,
            $action,
            $this->clock->now()->getTimestamp(),
        ));
        $this->entityManager->flush();
    }

    /**
     * Applies the change to the target account and records it, if the actor may change the target.
     *
     * Both accounts are locked in id order for a web action. An operator action locks only
     * the target and records the reserved operator id instead of an acting account.
     *
     * @param \Closure(Account): bool $isChangeable whether the target may be changed this way
     * @param \Closure(Account): bool $change returns whether something changed
     */
    private function change(Account $target, ?Account $actor, string $action, \Closure $isChangeable, \Closure $change, bool $unchangedIsSuccess = false): bool
    {
        $targetId = $target->getId();
        $operator = ! $actor instanceof Account;
        $actorId = $actor instanceof Account ? $actor->getId() : AccountAccessEvent::ACTOR_OPERATOR;
        if ($targetId === null || $actorId === null || $targetId === $actorId) {
            return false;
        }

        return $this->entityManager->wrapInTransaction(
            function (EntityManagerInterface $entityManager) use ($targetId, $actorId, $operator, $action, $isChangeable, $change, $unchangedIsSuccess): bool {
                $locked = [];
                foreach ($operator ? [$targetId] : [min($targetId, $actorId), max($targetId, $actorId)] as $id) {
                    $account = $entityManager->find(Account::class, $id);
                    if (! $account instanceof Account) {
                        return false;
                    }

                    $entityManager->lock($account, LockMode::PESSIMISTIC_WRITE);
                    $entityManager->refresh($account);
                    $locked[$id] = $account;
                }

                $managedTarget = $locked[$targetId];
                if ((! $operator && ! $this->isAdministrator($locked[$actorId])) || ! $isChangeable($managedTarget)) {
                    return false;
                }

                if (! $change($managedTarget)) {
                    return $unchangedIsSuccess;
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

    private function canPromote(Account $account): bool
    {
        return $account->getRole() === UserRole::User && $account->isEnabled();
    }

    private function grantAdministratorRights(Account $account): bool
    {
        if ($account->getRole() === UserRole::Admin) {
            return false;
        }

        $account->setRole(UserRole::Admin);

        return true;
    }

    private function isAdministrator(Account $account): bool
    {
        return $account->getRole() === UserRole::Admin && $account->isEnabled();
    }

    private function isRegularAccount(Account $account): bool
    {
        return $account->getRole() === UserRole::User && $account->isActivated();
    }
}
