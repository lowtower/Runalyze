<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

final readonly class RaceResultDetails
{
    /**
     * @param float $officialDistance [km]
     * @param float $officialTime [s]
     */
    public function __construct(
        public string $name = '',
        public float $officialDistance = 0.0,
        public float $officialTime = 0.0,
        public ?int $placeTotal = null,
        public ?int $placeGender = null,
        public ?int $placeAgeclass = null,
        public ?int $participantsTotal = null,
        public ?int $participantsGender = null,
        public ?int $participantsAgeclass = null
    ) {}

    /**
     * @param array<string, mixed> $row row of the table `raceresult`
     */
    public static function fromRow(array $row): self
    {
        $nullableInt = static fn (string $column): ?int => isset($row[$column]) ? (int) $row[$column] : null;

        return new self(
            (string) ($row['name'] ?? ''),
            (float) ($row['official_distance'] ?? 0.0),
            (float) ($row['official_time'] ?? 0.0),
            $nullableInt('place_total'),
            $nullableInt('place_gender'),
            $nullableInt('place_ageclass'),
            $nullableInt('participants_total'),
            $nullableInt('participants_gender'),
            $nullableInt('participants_ageclass')
        );
    }
}
