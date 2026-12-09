<?php

declare(strict_types=1);

namespace Runalyze\Translation;

use Closure;
use Runalyze\Configuration;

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
    public function run(Closure $callback): mixed
    {
        $previousTranslator = TranslatorRegistry::has() ? TranslatorRegistry::translator() : null;

        TranslatorRegistry::reset();

        try {
            return Configuration::withIsolatedState($callback);
        } finally {
            if ($previousTranslator === null) {
                TranslatorRegistry::reset();
            } else {
                TranslatorRegistry::set($previousTranslator);
            }
        }
    }
}
