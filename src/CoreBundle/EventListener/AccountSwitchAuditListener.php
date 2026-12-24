<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\EventListener;

use Runalyze\Bundle\CoreBundle\Component\Account\AccountAccessManager;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Http\Event\SwitchUserEvent;
use Symfony\Component\Security\Http\SecurityEvents;

/**
 * Adds the start and the end of every account switch to the access audit of the switched account.
 *
 * A failing audit write aborts the switch, so no administrator acts as another account unrecorded.
 */
final readonly class AccountSwitchAuditListener
{
    public function __construct(
        private TokenStorageInterface $tokenStorage,
        private AccountAccessManager $accessManager,
    ) {}

    #[AsEventListener(event: SecurityEvents::SWITCH_USER)]
    public function onSwitchUser(SwitchUserEvent $event): void
    {
        $token = $event->getToken();

        if ($token instanceof SwitchUserToken) {
            // Entering: the event carries the new token, the original one belongs to the administrator.
            $target = $event->getTargetUser();
            $actor = $token->getOriginalToken()->getUser();
            $started = true;
        } else {
            // Leaving: the token storage still holds the switched token until the listener returns.
            $current = $this->tokenStorage->getToken();
            if (! $current instanceof SwitchUserToken) {
                return;
            }

            $target = $current->getUser();
            $actor = $event->getTargetUser();
            $started = false;
        }

        if ($target instanceof Account && $actor instanceof Account) {
            $this->accessManager->recordAccountSwitch($target, $actor, $started);
        }
    }
}
