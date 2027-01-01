<?php

declare(strict_types=1);

namespace App\Component\Activity\BestEffort;

/**
 * Faster efforts result from defective GPS data.
 *
 * @see https://worldathletics.org/records/by-category/world-records Records of the men, as of January 2027
 */
final readonly class RunningWorldRecords
{
    /**
     * Distance [m] => time [s]
     */
    public const array TIMES = [
        200 => 19.19,
        400 => 43.03,
        800 => 100.91,
        1000 => 131.83,
        1609 => 222.66,
        3000 => 437.55,
        5000 => 755.36,
        10000 => 1571.0,
        21097 => 3411.0,
        42195 => 7170.0,
    ];

    /**
     * The pace of a record cannot be held longer than the record took, so it limits the distance of longer durations.
     *
     * @return float [m]
     */
    public static function distanceLimit(int $duration): float
    {
        $speed = 0.0;
        foreach (self::TIMES as $distance => $time) {
            if ($speed === 0.0 || $time <= $duration) {
                $speed = $distance / $time;
            }
        }

        return $speed * $duration;
    }
}
