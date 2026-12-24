<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Security\TwoFactor;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\AccountTwoFactor;
use Runalyze\Bundle\CoreBundle\Repository\AccountTwoFactorRepository;
use SensitiveParameter;
use Symfony\Component\Clock\ClockInterface;

final readonly class TwoFactorManager
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private AccountTwoFactorRepository $repository,
        private SecretCipher $cipher,
        private TotpAuthenticator $authenticator,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {}

    public function isEnabledFor(Account $account): bool
    {
        return $this->repository->findForAccount($account) instanceof AccountTwoFactor;
    }

    public function countRecoveryCodes(Account $account): int
    {
        return $this->repository->findForAccount($account)?->countRecoveryCodes() ?? 0;
    }

    /**
     * Ends all other sessions of the account and invalidates its remember-me cookies.
     *
     * @return ?list<string> the recovery codes, null if the code is not valid or two-factor authentication is already enabled
     */
    public function enable(Account $account, #[SensitiveParameter] string $secret, #[SensitiveParameter] string $code): ?array
    {
        $timestep = $this->authenticator->findTimestep($secret, $this->withoutWhitespace($code));
        if ($timestep === null) {
            return null;
        }

        return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($account, $secret, $timestep): ?array {
            $entityManager->refresh($account, LockMode::PESSIMISTIC_WRITE);
            if ($this->isEnabledFor($account)) {
                return null;
            }

            $recoveryCodes = RecoveryCodes::generate();
            $entityManager->persist(new AccountTwoFactor(
                $account,
                $this->cipher->encrypt($secret, $account->requireId()),
                RecoveryCodes::hashAll($recoveryCodes),
                $timestep,
                $this->clock->now()->getTimestamp(),
            ));
            $account->setAuthenticationVersion($account->getAuthenticationVersion() + 1);

            return $recoveryCodes;
        });
    }

    /**
     * Accepts a code of the authenticator app or a recovery code. Each code is accepted only once.
     */
    public function verify(Account $account, #[SensitiveParameter] string $code): bool
    {
        $code = $this->withoutWhitespace($code);

        return $this->entityManager->wrapInTransaction(function () use ($account, $code): bool {
            $twoFactor = $this->repository->findForAccountWithLock($account);
            if (! $twoFactor instanceof AccountTwoFactor) {
                return false;
            }

            if (preg_match('/\A\d{6}\z/', $code) !== 1) {
                return $twoFactor->useRecoveryCode(RecoveryCodes::hash($code));
            }

            $secret = $this->cipher->decrypt($twoFactor->getEncryptedSecret(), $account->requireId());
            if ($secret === null) {
                $this->logger->error('The two-factor secret of account {account} cannot be decrypted. Has APP_SECRET been changed?', [
                    'account' => $account->requireId(),
                ]);

                return false;
            }

            $timestep = $this->authenticator->findTimestep($secret, $code);

            return $timestep !== null && $twoFactor->useTimestep($timestep);
        });
    }

    /**
     * @return ?list<string> null if two-factor authentication is not enabled
     */
    public function regenerateRecoveryCodes(Account $account): ?array
    {
        return $this->entityManager->wrapInTransaction(function () use ($account): ?array {
            $twoFactor = $this->repository->findForAccountWithLock($account);
            if (! $twoFactor instanceof AccountTwoFactor) {
                return null;
            }

            $recoveryCodes = RecoveryCodes::generate();
            $twoFactor->replaceRecoveryCodes(RecoveryCodes::hashAll($recoveryCodes));

            return $recoveryCodes;
        });
    }

    /**
     * @return bool false if two-factor authentication was not enabled
     */
    public function disable(Account $account): bool
    {
        return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($account): bool {
            $twoFactor = $this->repository->findForAccountWithLock($account);
            if (! $twoFactor instanceof AccountTwoFactor) {
                return false;
            }

            $entityManager->remove($twoFactor);

            return true;
        });
    }

    private function withoutWhitespace(#[SensitiveParameter] string $code): string
    {
        return (string) preg_replace('/\s+/', '', $code);
    }
}
