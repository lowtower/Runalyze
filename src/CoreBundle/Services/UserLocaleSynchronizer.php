<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services;

use Runalyze\Language;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Translation\LocaleSwitcher;

final readonly class UserLocaleSynchronizer
{
    private const string SESSION_KEY = '_locale';

    public function __construct(
        private LocaleSwitcher $localeSwitcher,
        private SupportedLocales $supportedLocales
    ) {}

    /**
     * @throws SessionNotFoundException if a supported locale is applied to a request without a session
     */
    public function apply(Request $request, string $locale): void
    {
        if ($this->supportedLocales->resolve($locale) === null) {
            return;
        }

        $request->getSession()->set(self::SESSION_KEY, $locale);
        $request->setLocale($locale);
        $request->attributes->set(self::SESSION_KEY, $locale);

        $this->localeSwitcher->setLocale($locale);
        Language::setLanguage($locale, writeCookie: false);
    }
}
