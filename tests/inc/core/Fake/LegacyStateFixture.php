<?php

declare(strict_types=1);

namespace Runalyze\Tests\Fake;

use Closure;
use ReflectionProperty;
use Runalyze\Configuration;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Temporary translation and configuration state for tests of legacy code.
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

        $previousConfiguration = [];
        foreach (['Categories', 'ValuesFromDB', 'AccountID', 'readOnly'] as $name) {
            $previousConfiguration[$name] = new ReflectionProperty(Configuration::class, $name)->getValue();
        }

        TranslatorRegistry::reset();

        try {
            if ($translator instanceof TranslatorInterface) {
                TranslatorRegistry::set($translator);
            }

            Configuration::reset();

            return $callback();
        } finally {
            foreach ($previousConfiguration as $name => $value) {
                new ReflectionProperty(Configuration::class, $name)->setValue(null, $value);
            }

            if (! $previousTranslator instanceof TranslatorInterface) {
                TranslatorRegistry::reset();
            } else {
                TranslatorRegistry::set($previousTranslator);
            }
        }
    }
}
