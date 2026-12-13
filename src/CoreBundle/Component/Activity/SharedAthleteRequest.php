<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use Closure;
use Runalyze\Timezone;
use Runalyze\Translation\LegacyTranslationScope;
use Runalyze\Translation\TranslatorRegistry;
use SessionAccountHandler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class SharedAthleteRequest
{
    public function __construct(
        private RequestStack $requestStack,
        private LegacyTranslationScope $legacyTranslationScope
    ) {}

    /**
     * @template T
     * @param Closure(): T $render
     * @return T
     */
    public function renderForOwner(Request $request, int $accountId, int $timezone, TranslatorInterface $translator, Closure $render): mixed
    {
        return $this->render($request, $accountId, static function () use ($timezone, $translator, $render): mixed {
            $previousTimezone = date_default_timezone_get();

            try {
                date_default_timezone_set('UTC');
                Timezone::setPHPTimezone($timezone);
                TranslatorRegistry::set($translator);

                return $render();
            } finally {
                date_default_timezone_set($previousTimezone);
            }
        });
    }

    /**
     * The owner applies only while this request is current and its response is rendering.
     *
     * @template T
     * @param Closure(): T $render
     * @return T
     */
    public function render(Request $request, int $accountId, Closure $render): mixed
    {
        return $this->legacyTranslationScope->run(fn (): mixed => SessionAccountHandler::withAccountIdResolver(
            fn (): ?int => $this->requestStack->getCurrentRequest() === $request ? $accountId : null,
            $render
        ));
    }
}
