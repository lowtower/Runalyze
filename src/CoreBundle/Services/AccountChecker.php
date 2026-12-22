<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\DisabledException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

class AccountChecker implements UserCheckerInterface
{
    /**
     * @throws DisabledException
     */
    public function checkPreAuth(UserInterface $user): void
    {
        if (! $user instanceof Account) {
            return;
        }

        if (! $user->isActivated()) {
            throw new DisabledException('Your account has not been activated yet.');
        }

        if ($user->isSuspended()) {
            throw new DisabledException('Your account has been suspended.');
        }
    }

    /**
     * @throws DisabledException
     */
    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        if ($user instanceof Account && $user->getId() === null) {
            throw new DisabledException('The account has not been persisted.');
        }
    }
}
