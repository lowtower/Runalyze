<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\EventListener;

use Runalyze\Bundle\CoreBundle\Services\SupportedLocales;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

class LocaleListener implements EventSubscriberInterface
{
    private const string SESSION_KEY = '_locale';

    private const string LANGUAGE_KEY = 'lang';

    private const string LOCALE_RESOLVED_ATTRIBUTE = '_runalyze_locale_resolved';

    public function __construct(
        private readonly SupportedLocales $supportedLocales,
        private readonly RequestStack $requestStack
    ) {}

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();

        $routeLocale = $this->supportedLocales->resolve($request->attributes->get(self::SESSION_KEY));
        $defaultLocale = $this->supportedLocales->resolve($request->getDefaultLocale()) ?? 'en';

        setlocale(LC_NUMERIC, 'C');

        if ($event->isMainRequest()) {
            $locale = $routeLocale
                ?? $this->supportedLocales->resolve($this->readLocaleOfPreviousSession($request))
                ?? $this->supportedLocales->resolve($request->query->all()[self::LANGUAGE_KEY] ?? null)
                ?? $this->supportedLocales->resolve($request->cookies->all()[self::LANGUAGE_KEY] ?? null)
                ?? $request->getPreferredLanguage(array_values(array_unique([$defaultLocale, ...$this->supportedLocales->getCodes()])))
                ?? $defaultLocale;

            if ($this->mayWriteToSession($request, $routeLocale)) {
                $request->getSession()
                    ->set(self::SESSION_KEY, $locale);
            }
        } else {
            $locale = $routeLocale
                ?? $this->supportedLocales->resolve($this->requestStack->getParentRequest()?->getLocale())
                ?? $defaultLocale;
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
        if ($locale === null || ($request->cookies->all()[self::LANGUAGE_KEY] ?? null) === $locale) {
            return;
        }

        $response = $event->getResponse();
        $response->headers->setCookie(Cookie::create(
            self::LANGUAGE_KEY,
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
            // Resolve after routing and before Symfony applies the locale to the router and locale-aware services.
            KernelEvents::REQUEST => [['onKernelRequest', 17]],
            KernelEvents::RESPONSE => [['onKernelResponse', -10]],
        ];
    }
}
