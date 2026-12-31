<?php

declare(strict_types=1);

namespace App\Component\Dataset;

use Twig\Markup;

/**
 * Template and data for the content of a table cell, see templates/dataset/cell_content.html.twig
 */
final readonly class CellTemplate
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        public string $name,
        public array $data = []
    ) {}

    public static function pageLink(string $url, string|Markup|self $content, string $class = ''): self
    {
        return new self('dataset/column/page_link.html.twig', [
            'url' => $url,
            'content' => $content,
            'class' => $class,
        ]);
    }

    public static function windowLink(string $url, string|Markup|self $content, string $class = '', string $size = ''): self
    {
        return new self('dataset/column/window_link.html.twig', [
            'url' => $url,
            'content' => $content,
            'class' => $class,
            'size' => $size,
        ]);
    }

    /**
     * @param string $icon FontAwesome classes, e.g. "fa-trophy" or "fab fa-github"
     * @param string $tooltip can contain the tags em, strong, b, i and br
     */
    public static function icon(string $icon, string $tooltip = ''): self
    {
        return new self('dataset/column/icon.html.twig', [
            'icon' => $icon,
            'tooltip' => $tooltip,
        ]);
    }

    /**
     * If the text has at least $length characters, it is cut and a tooltip shows the full text.
     */
    public static function shortened(string $text, int $length): string|self
    {
        return mb_strlen($text) < $length ? $text : new self('dataset/column/shortened_text.html.twig', [
            'text' => $text,
            'length' => $length,
        ]);
    }
}
