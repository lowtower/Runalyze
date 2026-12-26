<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Section;

use Twig\Markup;

/**
 * Hint above or below the values of a row, see `activity/training_view/messages.html.twig`.
 */
final readonly class RowMessage
{
    private function __construct(
        public string $type,
        public string|Markup $text,
        public string $url,
        public string $windowSize
    ) {}

    /**
     * @param string $url opens a window
     */
    public static function info(string|Markup $text, string $url = '', string $windowSize = ''): self
    {
        return new self('info', $text, $url, $windowSize);
    }

    public static function warning(string $text): self
    {
        return new self('warning', $text, '', '');
    }
}
