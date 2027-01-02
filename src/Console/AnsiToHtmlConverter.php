<?php

declare(strict_types=1);

namespace App\Console;

use Twig\Markup;

final class AnsiToHtmlConverter
{
    private const string COLORED_TEXT = '/\033\[([\d;]*)m(.*?)\033\[[\d;]*m/';

    private const array STYLES = [
        '30' => 'color:var(--color-console-black)',
        '31' => 'color:var(--color-console-red)',
        '32' => 'color:var(--color-console-green)',
        '33' => 'color:var(--color-console-yellow)',
        '34' => 'color:var(--color-console-blue)',
        '35' => 'color:var(--color-console-magenta)',
        '36' => 'color:var(--color-console-cyan)',
        '37' => 'color:var(--color-console-white)',
        '40' => 'background-color:var(--color-neutral)',
        '41' => 'background-color:var(--color-error);color:var(--color-error-content)',
        '42' => 'background-color:var(--color-success);color:var(--color-success-content)',
        '43' => 'background-color:var(--color-warning);color:var(--color-warning-content)',
        '44' => 'background-color:var(--color-info);color:var(--color-info-content)',
        '45' => 'background-color:var(--color-secondary);color:var(--color-secondary-content)',
        '46' => 'background-color:var(--color-accent);color:var(--color-accent-content)',
        '47' => 'background-color:var(--color-neutral-content);color:var(--color-neutral)',
        '1' => 'font-weight:bold',
        '4' => 'text-decoration:underline',
        '8' => 'visibility:hidden',
    ];

    public static function convert(string $consoleOutput): Markup
    {
        return new Markup((string) preg_replace_callback(
            self::COLORED_TEXT,
            static fn (array $matches): string => sprintf(
                '<span style="%s">%s</span>',
                implode(';', array_intersect_key(self::STYLES, array_flip(explode(';', $matches[1])))),
                $matches[2]
            ),
            htmlspecialchars($consoleOutput, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        ), 'UTF-8');
    }
}
