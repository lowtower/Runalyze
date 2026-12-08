<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\EventListener;

use Runalyze\Language;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

class LocaleListener implements EventSubscriberInterface
{
    private const string SESSION_KEY = '_locale';

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();

        $supportedLocales = array_keys(Language::availableLanguages());
        $routeLocale = $this->supportedLocale($request->attributes->get(self::SESSION_KEY), $supportedLocales);
        $sessionLocale = $this->supportedLocale($this->readLocaleOfPreviousSession($request), $supportedLocales);
        $defaultLocale = $this->supportedLocale($request->getDefaultLocale(), $supportedLocales) ?? 'en';

        $locale = $routeLocale
            ?? $sessionLocale
            ?? $this->supportedLocale($request->query->all()[Language::GET_KEY] ?? null, $supportedLocales)
            ?? $this->supportedLocale($request->cookies->all()[Language::COOKIE_KEY] ?? null, $supportedLocales)
            ?? $request->getPreferredLanguage(array_values(array_unique([$defaultLocale, ...$supportedLocales])))
            ?? $defaultLocale;

        Language::setLanguage($locale);

        if ($this->mayWriteToSession($request, $routeLocale)) {
            $request->getSession()
                ->set(self::SESSION_KEY, $locale);
        }

        $request->setLocale($locale);
        $request->attributes->set(self::SESSION_KEY, $locale);
    }

    private function mayWriteToSession(Request $request, ?string $routeLocale): bool
    {
        return $request->hasSession() && ($routeLocale !== null || $request->hasPreviousSession());
    }

    /**
     * @param list<string> $supportedLocales
     */
    private function supportedLocale(mixed $locale, array $supportedLocales): ?string
    {
        return is_string($locale) && in_array($locale, $supportedLocales, true) ? $locale : null;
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
        ];
    }
}
