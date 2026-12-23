<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Security\TwoFactor;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Services\AccountChecker;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The API only knows usernames and passwords, which must not be sufficient for an account with two-factor authentication.
 */
final readonly class ApiAccountChecker implements UserCheckerInterface
{
    public function __construct(
        private AccountChecker $accountChecker,
        private TwoFactorManager $twoFactorManager,
    ) {}

    public function checkPreAuth(UserInterface $user): void
    {
        $this->accountChecker->checkPreAuth($user);
    }

    /**
     * @throws CustomUserMessageAccountStatusException
     */
    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        $this->accountChecker->checkPostAuth($user, $token);

        if ($user instanceof Account && $this->twoFactorManager->isEnabledFor($user)) {
            throw new CustomUserMessageAccountStatusException('The API is not available for accounts with two-factor authentication.');
        }
    }
}
