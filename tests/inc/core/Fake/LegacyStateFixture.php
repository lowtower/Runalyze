<?php

declare(strict_types=1);

namespace Runalyze\Tests\Fake;

use Closure;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Temporary translation state for tests of legacy code.
 */
final class LegacyStateFixture
{
    /**
     * @template T
     * @param Closure(): T $callback
     * @return T
     */
    public function run(Closure $callback, ?TranslatorInterface $translator = null): mixed
    {
        $previousTranslator = TranslatorRegistry::has() ? TranslatorRegistry::translator() : null;

        TranslatorRegistry::reset();

        try {
            if ($translator instanceof TranslatorInterface) {
                TranslatorRegistry::set($translator);
            }

            return $callback();
        } finally {
            if (! $previousTranslator instanceof TranslatorInterface) {
                TranslatorRegistry::reset();
            } else {
                TranslatorRegistry::set($previousTranslator);
            }
        }
    }
}
