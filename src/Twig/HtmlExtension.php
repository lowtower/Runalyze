<?php

declare(strict_types=1);

namespace App\Twig;

class HtmlExtension
{
    #[\Twig\Attribute\AsTwigFilter(name: 'nbsp', isSafe: ['html'], preEscape: 'html')]
    public function nbsp(string $string): string
    {
        return str_replace(' ', '&nbsp;', $string);
    }
}
