<?php

declare(strict_types=1);

namespace App\Component\Activity\BestEffort;

use DateTimeImmutable;

/**
 * Speed that can be sustained for a long time, estimated from the best times over three distances.
 *
 * Distance = D' + critical speed * time, so it is the slope of the regression line through the best times.
 * These three distances predicted the marathon time best in a study with the training data of 25,000 runners.
 *
 * @see https://pmc.ncbi.nlm.nih.gov/articles/PMC7664951
 */
final readonly class CriticalSpeed
{
    /**
     * [m], a subset of `BestEffortCalculator::DISTANCES`
     */
    public const array DISTANCES = [400, 800, 5000];

    /**
     * The study used the best times of the 16 weeks before a marathon.
     */
    public const int DAYS = 16 * 7;

    /**
     * @param array<int, float> $times best time [s] by distance [m], other distances are ignored
     * @return float|null [s/km], null if a distance is missing
     */
    public static function pace(array $times): ?float
    {
        $times = array_intersect_key($times, array_flip(self::DISTANCES));
        if (count($times) < count(self::DISTANCES)) {
            return null;
        }

        $meanTime = array_sum($times) / count($times);
        $meanDistance = array_sum(self::DISTANCES) / count(self::DISTANCES);
        $covariance = 0.0;
        $variance = 0.0;
        foreach ($times as $distance => $time) {
            $covariance += ($time - $meanTime) * ($distance - $meanDistance);
            $variance += ($time - $meanTime) ** 2;
        }

        return $covariance > 0.0 ? 1000 * $variance / $covariance : null;
    }

    /**
     * @param list<array{length: int, value: float, time: int}> $efforts
     * @param list<DateTimeImmutable> $months first days
     * @param DateTimeImmutable $today the current month ends today, later months have no value
     * @return list<?float> [s/km] at the end of each month
     */
    public static function paceByMonth(array $efforts, array $months, DateTimeImmutable $today): array
    {
        return array_map(static function (DateTimeImmutable $month) use ($efforts, $today): ?float {
            if ($month > $today) {
                return null;
            }

            $end = min($month->modify('+1 month'), $today->modify('+1 day'));
            $from = $end->modify('-' . self::DAYS . ' days')->getTimestamp();
            $until = $end->getTimestamp();
            $times = [];
            foreach ($efforts as $effort) {
                if ($effort['time'] >= $from && $effort['time'] < $until) {
                    $times[$effort['length']] = min($times[$effort['length']] ?? $effort['value'], $effort['value']);
                }
            }

            return self::pace($times);
        }, $months);
    }
}
