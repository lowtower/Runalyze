<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Tool;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Tool\HrvStatistics;

#[Group('default')]
final class HrvStatisticsTest extends TestCase
{
    public function testDeviations(): void
    {
        $statistics = new HrvStatistics([500, 510, 530, 550, 560]);

        $this->assertEqualsWithDelta(530.0, $statistics->mean, PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(sqrt((30 ** 2 + 20 ** 2 + 20 ** 2 + 30 ** 2) / 4), $statistics->sdnn, 0.0001);
        $this->assertEqualsWithDelta(sqrt((10 ** 2 + 20 ** 2 + 20 ** 2 + 10 ** 2) / 4), $statistics->rmssd, 0.0001);
        $this->assertEqualsWithDelta(sqrt(4 * 5 ** 2 / 4), $statistics->sdsd, 0.0001);
    }

    public function testDeviationOfFiveMinuteAverages(): void
    {
        $intervals = [];
        foreach ([1000, 1010, 1020, 1030, 1040] as $average) {
            array_push($intervals, ...array_fill(0, intdiv(300_000, $average) + 1, $average));
        }

        $this->assertEqualsWithDelta(
            sqrt((20 ** 2 + 10 ** 2 + 10 ** 2 + 20 ** 2) / 4),
            new HrvStatistics($intervals)
                ->sdann,
            0.0001
        );
    }

    public function testDeviationOfFiveMinuteAveragesNeedsTwoCompleteSections(): void
    {
        $this->assertEqualsWithDelta(0.0, new HrvStatistics(array_fill(0, 600, 1000))->sdann, PHP_FLOAT_EPSILON);
    }

    /**
     * @param list<int> $intervals
     */
    #[DataProvider('successiveDifferences')]
    public function testProportionOfLargeDifferences(float $pnn20, float $pnn50, array $intervals): void
    {
        $statistics = new HrvStatistics($intervals);

        $this->assertEqualsWithDelta($pnn20, $statistics->pnn20, PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta($pnn50, $statistics->pnn50, PHP_FLOAT_EPSILON);
    }

    /**
     * @return iterable<string, array{float, float, list<int>}>
     */
    public static function successiveDifferences(): iterable
    {
        yield 'mixed' => [0.6, 0.4, [500, 510, 550, 650, 610, 510, 500, 500, 400, 500]];
        yield 'exactly 20 ms' => [0.0, 0.0, [500, 520]];
        yield 'exactly 50 ms' => [0.5, 0.0, [500, 550]];
    }

    /**
     * @param list<int> $intervals
     */
    #[DataProvider('tooFewIntervals')]
    public function testAllValuesAreZeroForTooFewIntervals(array $intervals): void
    {
        $this->assertSame([
            'mean' => 0.0,
            'sdnn' => 0.0,
            'sdann' => 0.0,
            'rmssd' => 0.0,
            'sdsd' => 0.0,
            'pnn50' => 0.0,
            'pnn20' => 0.0,
        ], get_object_vars(new HrvStatistics($intervals)));
    }

    /**
     * @return iterable<string, array{list<int>}>
     */
    public static function tooFewIntervals(): iterable
    {
        yield 'none' => [[]];
        yield 'one' => [[500]];
    }
}
