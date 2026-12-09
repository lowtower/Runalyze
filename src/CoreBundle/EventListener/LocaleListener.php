<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\EventListener;

use Runalyze\Bundle\CoreBundle\Services\SupportedLocales;
use Runalyze\Language;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

class LocaleListener implements EventSubscriberInterface
{
    private const string SESSION_KEY = '_locale';

    private const string LOCALE_RESOLVED_ATTRIBUTE = '_runalyze_locale_resolved';

    public function __construct(
        private readonly SupportedLocales $supportedLocales
    ) {}

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();

        $supportedLocales = $this->supportedLocales->getCodes();
        $routeLocale = $this->supportedLocales->resolve($request->attributes->get(self::SESSION_KEY));
        $sessionLocale = $this->supportedLocales->resolve($this->readLocaleOfPreviousSession($request));
        $defaultLocale = $this->supportedLocales->resolve($request->getDefaultLocale()) ?? 'en';

        $locale = $routeLocale
            ?? $sessionLocale
            ?? $this->supportedLocales->resolve($request->query->all()[Language::GET_KEY] ?? null)
            ?? $this->supportedLocales->resolve($request->cookies->all()[Language::COOKIE_KEY] ?? null)
            ?? $request->getPreferredLanguage(array_values(array_unique([$defaultLocale, ...$supportedLocales])))
            ?? $defaultLocale;

        Language::setLanguage($locale, writeCookie: false);

        if ($this->mayWriteToSession($request, $routeLocale)) {
            $request->getSession()
                ->set(self::SESSION_KEY, $locale);
        }

        $request->setLocale($locale);
        $request->attributes->set(self::SESSION_KEY, $locale);
        $request->attributes->set(self::LOCALE_RESOLVED_ATTRIBUTE, true);
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (! $event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        if ($request->attributes->get(self::LOCALE_RESOLVED_ATTRIBUTE) !== true) {
            return;
        }

        $locale = $this->supportedLocales->resolve($request->getLocale());
        if ($locale === null || ($request->cookies->all()[Language::COOKIE_KEY] ?? null) === $locale) {
            return;
        }

        $response = $event->getResponse();
        $response->headers->setCookie(Cookie::create(
            Language::COOKIE_KEY,
            $locale,
            path: $request->getBasePath() . '/',
            secure: $request->isSecure(),
            httpOnly: false
        ));
        $response->setPrivate();
    }

    private function mayWriteToSession(Request $request, ?string $routeLocale): bool
    {
        return $request->hasSession() && ($routeLocale !== null || $request->hasPreviousSession());
    }

    private function readLocaleOfPreviousSession(Request $request): ?string
    {
        if (! $request->hasPreviousSession()) {
            return null;
        }

        $locale = $request->getSession()
            ->get(self::SESSION_KEY);

        return is_string($locale) && $locale !== '' ? $locale : null;
    }

    /**
     * @return array<string, array<int, array{0: string, 1: int}>>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            // must be registered after the default Locale listener
            KernelEvents::REQUEST => [['onKernelRequest', 15]],
            KernelEvents::RESPONSE => [['onKernelResponse', -10]],
        ];
    }
}
