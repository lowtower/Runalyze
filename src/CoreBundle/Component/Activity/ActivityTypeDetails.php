<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

final readonly class ActivityTypeDetails
{
    public function __construct(
        public ?int $id = null,
        public string $name = '',
        public string $abbreviation = '',
        public bool $isQualitySession = false
    ) {}

    /**
     * @param array<string, mixed> $row row of the table `type`, may be empty
     */
    public static function fromRow(array $row): self
    {
        return new self(
            isset($row['id']) ? (int) $row['id'] : null,
            (string) ($row['name'] ?? ''),
            (string) ($row['abbr'] ?? ''),
            (bool) ($row['quality_session'] ?? false)
        );
    }
}
