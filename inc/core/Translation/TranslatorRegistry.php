<?php

declare(strict_types=1);

namespace Runalyze\Translation;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Static bridge to give legacy code outside the Symfony container access to the translator.
 *
 * The registry is filled by the Frontend bootstrap and must not be used by
 * modern code, which receives the translator via dependency injection instead.
 */
final class TranslatorRegistry
{
    private static ?TranslatorInterface $translator = null;

    public static function set(TranslatorInterface $translator): void
    {
        self::$translator = $translator;
    }

    public static function has(): bool
    {
        return self::$translator instanceof \Symfony\Contracts\Translation\TranslatorInterface;
    }

    /**
     * @throws \LogicException when no translator has been registered yet
     */
    public static function translator(): TranslatorInterface
    {
        if (! self::$translator instanceof \Symfony\Contracts\Translation\TranslatorInterface) {
            throw new \LogicException('No translator has been registered, call TranslatorRegistry::set() first.');
        }

        return self::$translator;
    }
}
