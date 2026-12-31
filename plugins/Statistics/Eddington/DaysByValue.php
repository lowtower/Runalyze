<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\Eddington;

final class DaysByValue
{
    /**
     * @param array<float> $values one total per day
     * @return array<int, int> number of days with at least the value of the key, from 1 to the first value without days
     */
    public static function count(array $values): array
    {
        $reached = array_count_values(array_map(intval(...), $values));
        $highest = $reached === [] ? 0 : max(array_keys($reached));

        $days = 0;
        $counts = [];
        for ($value = $highest + 1; $value >= 1; --$value) {
            $days += $reached[$value] ?? 0;
            $counts[$value] = $days;
        }

        return array_reverse($counts, true);
    }
}
