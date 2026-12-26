<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Html;

/**
 * The messages can contain HTML and are not escaped.
 */
final class MessageRenderer
{
    public static function info(string $html): string
    {
        return '<p class="info">' . $html . '</p>';
    }

    public static function error(string $html): string
    {
        return '<p class="error">' . $html . '</p>';
    }

    public static function warning(string $html): string
    {
        return '<p class="warning">' . $html . '</p>';
    }

    public static function okay(string $html): string
    {
        return '<p class="okay">' . $html . '</p>';
    }
}
