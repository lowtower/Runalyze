<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\Eddington;

final class DaysByDistance
{
    /**
     * @param array<float> $distances one total per day
     * @return array<int, int> number of days with at least the distance of the key, from 1 to the first distance without days
     */
    public static function count(array $distances): array
    {
        $reached = array_count_values(array_map(intval(...), $distances));
        $longest = $reached === [] ? 0 : max(array_keys($reached));

        $days = 0;
        $counts = [];
        for ($distance = $longest + 1; $distance >= 1; --$distance) {
            $days += $reached[$distance] ?? 0;
            $counts[$distance] = $days;
        }

        return array_reverse($counts, true);
    }
}
