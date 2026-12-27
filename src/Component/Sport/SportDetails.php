<?php

declare(strict_types=1);

namespace App\Component\Sport;

use App\Component\Activity\Tool\PaceZones;
use App\Component\Html\IconRenderer;
use App\Component\Unit\PaceUnit;

/**
 * Sport of an activity as it is needed to display the activity.
 *
 * @phpstan-import-type PaceZone from PaceZones
 */
final readonly class SportDetails
{
    /**
     * @param list<string> $hrZoneBounds
     * @param list<PaceZone> $paceZones
     */
    public function __construct(
        public ?int $id = null,
        public string $name = '',
        public string $iconClass = '',
        public PaceUnit $paceUnit = PaceUnit::KilometerPerHour,
        public InternalSport $internalSport = InternalSport::Generic,
        public bool $hasDistances = false,
        public bool $isOutside = false,
        public bool $isMain = false,
        public array $hrZoneBounds = [],
        public int $mainEquipmentTypeId = 0,
        public array $paceZones = []
    ) {}

    /**
     * @param array<string, mixed> $row row of the table `sport`, may be empty
     */
    public static function fromRow(array $row): self
    {
        $hrZoneBounds = (string) ($row['hr_zone_bounds'] ?? '');

        return new self(
            isset($row['id']) ? (int) $row['id'] : null,
            (string) ($row['name'] ?? ''),
            (string) ($row['img'] ?? ''),
            (isset($row['speed']) ? PaceUnit::tryFrom((int) $row['speed']) : null) ?? PaceUnit::KilometerPerHour,
            InternalSport::tryFrom((int) ($row['internal_sport_id'] ?? 0)) ?? InternalSport::Generic,
            (bool) ($row['distances'] ?? false),
            (bool) ($row['outside'] ?? false),
            (bool) ($row['is_main'] ?? false),
            $hrZoneBounds === '' ? [] : explode('|', $hrZoneBounds),
            (int) ($row['main_equipmenttypeid'] ?? 0),
            json_decode((string) ($row['pace_zones'] ?? ''), true) ?? []
        );
    }

    public function icon(): string
    {
        return IconRenderer::renderElement($this->iconClass);
    }
}
