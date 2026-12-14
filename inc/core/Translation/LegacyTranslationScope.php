<?php

declare(strict_types=1);

namespace Runalyze\Translation;

use Closure;
use Runalyze\Configuration;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Isolates the legacy translation and configuration state during scoped rendering.
 */
final class LegacyTranslationScope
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

            return Configuration::withIsolatedState($callback);
        } finally {
            if (! $previousTranslator instanceof TranslatorInterface) {
                TranslatorRegistry::reset();
            } else {
                TranslatorRegistry::set($previousTranslator);
            }
        }
    }
}
