<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Html;

final class TooltipRenderer
{
    public const string POSITION_LEFT = 'atLeft';

    public const string POSITION_RIGHT = 'atRight';

    public static function attributes(string $content, string $position = '', bool $doubleEncode = true, bool $renderEmpty = false): string
    {
        if ($content === '' && ! $renderEmpty) {
            return '';
        }

        $flags = ENT_QUOTES | ENT_SUBSTITUTE | ($doubleEncode ? ENT_HTML401 : ENT_HTML5);
        $attributes = 'rel="tooltip" title="' . htmlspecialchars($content, $flags, 'UTF-8', $doubleEncode) . '"';

        if ($position !== '') {
            $attributes .= ' class="' . htmlspecialchars($position, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
        }

        return $attributes;
    }

    /**
     * Wrap existing HTML without escaping the wrapped markup.
     */
    public static function wrap(string $html, string $content, string $position = '', bool $doubleEncode = true, bool $renderEmpty = false): string
    {
        $attributes = self::attributes($content, $position, $doubleEncode, $renderEmpty);

        return $attributes === '' ? $html : '<span ' . $attributes . '>' . $html . '</span>';
    }
}
