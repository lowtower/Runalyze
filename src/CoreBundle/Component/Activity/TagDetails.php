<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

final readonly class TagDetails
{
    public function __construct(
        public ?int $id = null,
        public string $name = ''
    ) {}

    /**
     * @param array<string, mixed> $row row of the table `tag`, may be empty
     */
    public static function fromRow(array $row): self
    {
        return new self(
            isset($row['id']) ? (int) $row['id'] : null,
            (string) ($row['tag'] ?? '')
        );
    }
}
