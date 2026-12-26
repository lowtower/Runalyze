<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Console;

use Twig\Markup;

final class AnsiToHtmlConverter
{
    private const string COLORED_TEXT = '/\033\[([\d;]*)m(.*?)\033\[[\d;]*m/';

    private const array STYLES = [
        '30' => 'color:rgba(0,0,0,1)',
        '31' => 'color:rgba(230,50,50,1)',
        '32' => 'color:rgba(50,230,50,1)',
        '33' => 'color:rgba(230,230,50,1)',
        '34' => 'color:rgba(50,50,230,1)',
        '35' => 'color:rgba(230,50,150,1)',
        '36' => 'color:rgba(50,230,230,1)',
        '37' => 'color:rgba(250,250,250,1)',
        '40' => 'color:rgba(0,0,0,1)',
        '41' => 'background-color:rgba(230,50,50,1)',
        '42' => 'background-color:rgba(50,230,50,1)',
        '43' => 'background-color:rgba(230,230,50,1)',
        '44' => 'background-color:rgba(50,50,230,1)',
        '45' => 'background-color:rgba(230,50,150,1)',
        '46' => 'background-color:rgba(50,230,230,1)',
        '47' => 'background-color:rgba(250,250,250,1)',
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
