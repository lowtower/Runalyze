<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset;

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

    /**
     * @param string $html is not escaped
     */
    public static function windowLink(string $url, string $html, string $class = '', string $size = ''): self
    {
        return new self('dataset/column/window_link.html.twig', [
            'url' => $url,
            'content' => new Markup($html, 'UTF-8'),
            'class' => $class,
            'size' => $size,
        ]);
    }
}
