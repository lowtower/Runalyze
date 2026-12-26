<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Tool;

/**
 * R-R intervals without measurement errors
 */
final readonly class RrIntervals
{
    /**
     * An interval may differ from one of its neighbours by this proportion
     *
     * @see http://www.zhb.uni-luebeck.de/epubs/ediss1118.pdf, 2.4.2.1
     */
    private const float MAXIMAL_DEVIATION = 0.75;

    /**
     * Longer intervals are always errors [ms]
     */
    private const int MAXIMUM = 2000;

    /**
     * @var list<float|int|numeric-string> [ms]
     */
    public array $intervals;

    /**
     * Proportion of removed intervals, 0.0 to 1.0
     */
    public float $anomalies;

    /**
     * @param array<int, float|int|numeric-string|null> $recordedIntervals [ms]
     */
    public function __construct(array $recordedIntervals)
    {
        $recorded = array_values(array_filter(
            $recordedIntervals,
            static fn (float|int|string|null $interval): bool => $interval !== null && (float) $interval !== 0.0
        ));
        $intervals = [];

        foreach ($recorded as $i => $interval) {
            if ($i === 0 || ($interval < self::MAXIMUM && (
                self::isSimilar($interval, $recorded[$i - 1])
                || self::isSimilar($interval, $recorded[$i + 1] ?? $interval)
            ))) {
                $intervals[] = $interval;
            }
        }

        $this->intervals = $intervals;
        $this->anomalies = match (true) {
            $recordedIntervals === [] => 0.0,
            $recorded === [] => 1.0,
            default => (count($recorded) - count($intervals)) / count($recorded),
        };
    }

    /**
     * @param float|int|numeric-string $interval
     * @param float|int|numeric-string $neighbour
     */
    private static function isSimilar(float|int|string $interval, float|int|string $neighbour): bool
    {
        $ratio = $interval / $neighbour;

        return max($ratio, 1 / $ratio) <= 1 + self::MAXIMAL_DEVIATION;
    }
}
