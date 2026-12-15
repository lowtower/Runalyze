<?php

declare(strict_types=1);

namespace Runalyze\Translation;

use LogicException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Static bridge to give legacy code outside the Symfony container access to the translator.
 *
 * Legacy callers must register a translator explicitly or use an isolated
 * translation scope. Modern code receives the translator via dependency injection instead.
 */
final class TranslatorRegistry
{
    private static ?TranslatorInterface $translator = null;

    public static function set(TranslatorInterface $translator): void
    {
        self::$translator = $translator;
    }

    public static function reset(): void
    {
        self::$translator = null;
    }

    public static function has(): bool
    {
        return self::$translator instanceof TranslatorInterface;
    }

    /**
     * @throws LogicException when no translator has been registered yet
     */
    public static function translator(): TranslatorInterface
    {
        if (! self::$translator instanceof TranslatorInterface) {
            throw new LogicException('No translator has been registered, call TranslatorRegistry::set() first.');
        }

        return self::$translator;
    }
}
