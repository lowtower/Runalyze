<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Html;

final class IconRenderer
{
    /**
     * @param string $fontAwesomeClasses e.g. "fa-trophy" or "fab fa-github"
     * @param string $tooltip can contain HTML
     */
    public static function render(string $fontAwesomeClasses, string $tooltip = ''): string
    {
        return self::renderElement('fa fa-fw ' . $fontAwesomeClasses, $tooltip);
    }

    /**
     * @param string $content inner HTML, is not escaped
     */
    public static function renderElement(string $classes, string $tooltip = '', string $content = ''): string
    {
        $attributes = TooltipRenderer::attributes($tooltip, doubleEncode: false);

        return '<i class="' . htmlspecialchars($classes) . '"' . ($attributes === '' ? '' : ' ' . $attributes) . '>' . $content . '</i>';
    }
}
