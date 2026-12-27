<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\Eddington;

final class EddingtonHistory
{
    /**
     * @param array<int, float> $distances one total per day, in chronological order
     * @return array<int, int> the number after the first day and after each day that raised it
     */
    public static function fromDistances(array $distances): array
    {
        $history = [];
        $number = 0;
        $daysForNext = 0;
        $daysByDistance = [];

        foreach ($distances as $day => $distance) {
            $distance = (int) $distance;
            $previous = $number;
            if ($distance > $number) {
                $daysByDistance[$distance] = ($daysByDistance[$distance] ?? 0) + 1;
                ++$daysForNext;
            }

            while ($daysForNext > $number) {
                ++$number;
                $daysForNext -= $daysByDistance[$number] ?? 0;
            }

            if ($history === [] || $number !== $previous) {
                $history[$day] = $number;
            }
        }

        return $history;
    }
}
