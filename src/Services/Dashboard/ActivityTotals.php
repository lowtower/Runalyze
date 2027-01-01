<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Component\Activity\ActivitySummary;

final readonly class ActivityTotals
{
    /**
     * @param float $distance [km]
     * @param float $duration [s]
     * @param int $elevation [m]
     */
    private function __construct(
        public int $count,
        public float $distance,
        public float $duration,
        public int $elevation,
        public int $trimp
    ) {}

    /**
     * @param list<ActivitySummary> $activities
     */
    public static function of(array $activities): self
    {
        return new self(
            count($activities),
            array_sum(array_map(static fn (ActivitySummary $activity): float => $activity->distance ?? 0.0, $activities)),
            array_sum(array_map(static fn (ActivitySummary $activity): float => $activity->duration, $activities)),
            array_sum(array_map(static fn (ActivitySummary $activity): int => $activity->elevation ?? 0, $activities)),
            array_sum(array_map(static fn (ActivitySummary $activity): int => $activity->trimp ?? 0, $activities))
        );
    }
}
