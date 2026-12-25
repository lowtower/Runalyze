<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Twig;

use Runalyze\Bundle\CoreBundle\Component\Html\MessageRenderer;

class HtmlExtension
{
    /**
     * @codeCoverageIgnore
     */
    #[\Twig\Attribute\AsTwigFilter(name: 'info', isSafe: ['html'])]
    public function info(string $string): string
    {
        return MessageRenderer::info($string);
    }

    /**
     * @codeCoverageIgnore
     */
    #[\Twig\Attribute\AsTwigFilter(name: 'error', isSafe: ['html'])]
    public function error(string $string): string
    {
        return MessageRenderer::error($string);
    }

    /**
     * @codeCoverageIgnore
     */
    #[\Twig\Attribute\AsTwigFilter(name: 'warning', isSafe: ['html'])]
    public function warning(string $string): string
    {
        return MessageRenderer::warning($string);
    }

    /**
     * @codeCoverageIgnore
     */
    #[\Twig\Attribute\AsTwigFilter(name: 'okay', isSafe: ['html'])]
    public function okay(string $string): string
    {
        return MessageRenderer::okay($string);
    }

    #[\Twig\Attribute\AsTwigFilter(name: 'nbsp', isSafe: ['html'], preEscape: 'html')]
    public function nbsp(string $string): string
    {
        return str_replace(' ', '&nbsp;', $string);
    }

    #[\Twig\Attribute\AsTwigFilter(name: 'nonbsp', isSafe: ['html'])]
    public function nonbsp(string $string): string
    {
        return str_replace('&nbsp;', ' ', $string);
    }
}
