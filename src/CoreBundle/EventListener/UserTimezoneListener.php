<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\EventListener;

use DateInvalidTimeZoneException;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

class UserTimezoneListener
{
    public function __construct(
        private readonly TokenStorageInterface $token
    ) {}

    #[AsEventListener(event: 'kernel.request')]
    public function onKernelRequest(): void
    {
        $user = $this->token->getToken()?->getUser();

        if (! $user instanceof Account) {
            return;
        }

        try {
            $timezone = $user->getDateTimeZone();
        } catch (DateInvalidTimeZoneException) {
            return;
        }

        date_default_timezone_set($timezone->getName());
    }
}
