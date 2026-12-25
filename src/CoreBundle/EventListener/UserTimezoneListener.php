<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\EventListener;

use DateTimeZone;
use Exception;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Parameter\Application\Timezone;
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

        $timezoneName = Timezone::getFullNameByEnum($user->getTimezone());

        try {
            new DateTimeZone($timezoneName);
        } catch (Exception) {
            return;
        }

        date_default_timezone_set($timezoneName);
    }
}
