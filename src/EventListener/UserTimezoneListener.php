<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\Account;
use DateInvalidTimeZoneException;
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
