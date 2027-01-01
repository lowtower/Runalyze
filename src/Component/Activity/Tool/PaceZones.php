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
     * Number of consecutive points of an activity that get their average pace
     */
    public const int SECTION_SIZE = 10;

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

    /**
     * @param array<int, float|int> $histogram seconds by pace [s/km]
     * @return list<array{index: int, color: string|null, percentage: float}> slowest zone first, without unused zones
     */
    public function shares(array $histogram): array
    {
        $numberOfZones = count($this->zones);
        $total = array_sum($histogram);
        if ($numberOfZones === 0 || $total <= 0) {
            return [];
        }

        $seconds = array_fill(0, $numberOfZones + 1, 0);
        foreach ($histogram as $pace => $duration) {
            $seconds[$this->indexFor($pace)] += $duration;
        }

        $shares = [];
        foreach (array_reverse($seconds, true) as $index => $duration) {
            if ($duration > 0) {
                $shares[] = [
                    'index' => $index,
                    'color' => ZoneColor::forPosition($numberOfZones - $index, $numberOfZones),
                    'percentage' => 100.0 * $duration / $total,
                ];
            }
        }

        return $shares;
    }
}
