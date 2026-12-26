<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration;

use Twig\Markup;

final readonly class SettingsFieldset
{
    /**
     * @param string $category key of the configuration category
     * @param list<SettingsField> $fields
     */
    public function __construct(
        public string $category,
        public string|Markup $title,
        public array $fields
    ) {}
}
