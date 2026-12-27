<?php

declare(strict_types=1);

namespace App\Component\Activity\Tool;

/**
 * Pace zones of a sport. A zone contains its own pace and everything faster, up to the pace of the next faster zone.
 *
 * @phpstan-type PaceZone array{pace: float|int, name?: string|null}
 */
final readonly class PaceZones
{
    /**
     * @var list<PaceZone> fastest zone first
     */
    public array $zones;

    /**
     * @param array<array-key, PaceZone> $zones paces in seconds per kilometer
     */
    public function __construct(array $zones)
    {
        usort($zones, static fn (array $a, array $b): int => $a['pace'] <=> $b['pace']);

        $this->zones = $zones;
    }

    /**
     * @param int $pace [s/km], 0 without movement
     * @return int index in the zones, or their number if the pace is slower than all zones
     */
    public function indexFor(int $pace): int
    {
        if ($pace > 0) {
            foreach ($this->zones as $index => $zone) {
                if ($pace <= $zone['pace']) {
                    return $index;
                }
            }
        }

        return count($this->zones);
    }
}
