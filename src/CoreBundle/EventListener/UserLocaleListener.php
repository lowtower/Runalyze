<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\EventListener;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Language;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\Event\InteractiveLoginEvent;
use Symfony\Component\Security\Http\Event\SwitchUserEvent;
use Symfony\Component\Translation\LocaleSwitcher;

class UserLocaleListener
{
    private const string SESSION_KEY = '_locale';

    public function __construct(
        private readonly LocaleSwitcher $localeSwitcher
    ) {}

    /**
     * @throws SessionNotFoundException if the user has a language but the request has no session
     */
    #[AsEventListener(event: 'security.interactive_login')]
    public function onInteractiveLogin(InteractiveLoginEvent $event): void
    {
        $this->applyLocaleFor($event->getRequest(), $event->getAuthenticationToken()->getUser());
    }

    /**
     * @throws SessionNotFoundException if the target user has a language but the request has no session
     */
    #[AsEventListener(event: 'security.switch_user')]
    public function onSwitchUser(SwitchUserEvent $event): void
    {
        $this->applyLocaleFor($event->getRequest(), $event->getTargetUser());
    }

    /**
     * @throws SessionNotFoundException if the user has a language but the request has no session
     */
    private function applyLocaleFor(Request $request, mixed $user): void
    {
        if (! $user instanceof Account || ! isset(Language::availableLanguages()[$user->getLanguage()])) {
            return;
        }

        $locale = $user->getLanguage();

        $request->getSession()->set(self::SESSION_KEY, $locale);
        $request->setLocale($locale);
        $request->attributes->set(self::SESSION_KEY, $locale);

        $this->localeSwitcher->setLocale($locale);
        Language::setLanguage($locale);
    }
}
