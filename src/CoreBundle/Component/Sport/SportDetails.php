<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Sport;

use Runalyze\Bundle\CoreBundle\Component\Html\IconRenderer;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;

/**
 * Sport of an activity as it is needed to display the activity.
 */
final readonly class SportDetails
{
    /**
     * @param list<string> $hrZoneBounds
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
        public int $mainEquipmentTypeId = 0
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
            (int) ($row['main_equipmenttypeid'] ?? 0)
        );
    }

    public function icon(): string
    {
        return IconRenderer::renderElement($this->iconClass);
    }
}
