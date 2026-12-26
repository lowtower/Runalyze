<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Tool;

/**
 * Statistics of the heart rate variability, all values are zero for less than two intervals
 */
final readonly class HrvStatistics
{
    private const int FIVE_MINUTES = 300_000;

    /**
     * Average interval [ms]
     */
    public float $mean;

    /**
     * Standard deviation of the intervals [ms]
     */
    public float $sdnn;

    /**
     * Standard deviation of the averages of five minutes [ms]
     */
    public float $sdann;

    /**
     * Root mean square of successive differences [ms]
     */
    public float $rmssd;

    /**
     * Standard deviation of successive differences [ms]
     */
    public float $sdsd;

    /**
     * Proportion of successive differences larger than 50 ms, 0.0 to 1.0
     */
    public float $pnn50;

    /**
     * Proportion of successive differences larger than 20 ms, 0.0 to 1.0
     */
    public float $pnn20;

    /**
     * @param list<float|int|numeric-string> $intervals [ms]
     */
    public function __construct(array $intervals)
    {
        $count = count($intervals);
        $differences = [];

        for ($i = 1; $i < $count; ++$i) {
            $differences[] = abs($intervals[$i] - $intervals[$i - 1]);
        }

        if ($differences === []) {
            $this->mean = 0.0;
            $this->sdnn = 0.0;
            $this->sdann = 0.0;
            $this->rmssd = 0.0;
            $this->sdsd = 0.0;
            $this->pnn50 = 0.0;
            $this->pnn20 = 0.0;

            return;
        }

        $this->mean = array_sum($intervals) / $count;
        $this->sdnn = self::standardDeviation($intervals, $this->mean, $count - 1);
        $this->sdann = self::standardDeviationOfFiveMinuteAverages($intervals);
        $this->rmssd = self::standardDeviation($differences, 0.0, $count - 1);
        $this->sdsd = self::standardDeviation($differences, array_sum($differences) / ($count - 1), $count - 1);
        $this->pnn50 = self::numberAbove(50, $differences) / $count;
        $this->pnn20 = self::numberAbove(20, $differences) / $count;
    }

    /**
     * @param list<float|int|numeric-string> $intervals
     */
    private static function standardDeviationOfFiveMinuteAverages(array $intervals): float
    {
        $averages = [];
        $sum = 0;
        $number = 0;

        foreach ($intervals as $interval) {
            $sum += $interval;
            ++$number;

            if ($sum > self::FIVE_MINUTES) {
                $averages[] = $sum / $number;
                $sum = 0;
                $number = 0;
            }
        }

        $count = count($averages);

        return $count < 2 ? 0.0 : self::standardDeviation($averages, array_sum($averages) / $count, $count - 1);
    }

    /**
     * @param list<float|int|numeric-string> $values
     */
    private static function standardDeviation(array $values, float $mean, int $degreesOfFreedom): float
    {
        $sum = 0;

        foreach ($values as $value) {
            $sum += ($value - $mean) ** 2;
        }

        return sqrt($sum / $degreesOfFreedom);
    }

    /**
     * @param list<float|int> $differences
     */
    private static function numberAbove(int $limit, array $differences): int
    {
        return count(array_filter($differences, static fn (float|int $difference): bool => $difference > $limit));
    }
}
