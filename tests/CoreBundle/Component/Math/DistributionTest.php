<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Math;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Math\Distribution;

#[Group('default')]
final class DistributionTest extends TestCase
{
    public function testStatistics(): void
    {
        $distribution = new Distribution([
            90 => 15,
            0 => 5,
            85 => 10,
            80 => 10,
        ]);

        $this->assertSame(0.0, $distribution->min());
        $this->assertSame(90.0, $distribution->max());
        $this->assertSame(75.0, $distribution->mean());
        $this->assertSame(85.0, $distribution->median());
        $this->assertSame(90.0, $distribution->mode());
        $this->assertSame(818.75, $distribution->variance());
        $this->assertEqualsWithDelta(28.6138, $distribution->stdDev(), 0.0001);
        $this->assertEqualsWithDelta(0.3815, $distribution->coefficientOfVariation(), 0.0001);
    }

    public function testSmallestValueIsTheModeIfSeveralAreEquallyCommon(): void
    {
        $this->assertSame(10.0, new Distribution([
            30 => 2,
            20 => 1,
            10 => 2,
        ])->mode());
    }

    #[DataProvider('distributionsWithoutWeight')]
    public function testStatisticsWithoutWeight(Distribution $distribution): void
    {
        $this->assertSame(0.0, $distribution->mean());
        $this->assertSame(0.0, $distribution->variance());
        $this->assertSame(0.0, $distribution->stdDev());
        $this->assertSame(0.0, $distribution->coefficientOfVariation());
    }

    /**
     * @return iterable<string, array{Distribution}>
     */
    public static function distributionsWithoutWeight(): iterable
    {
        yield 'no values' => [new Distribution([])];
        yield 'no time has passed' => [Distribution::fromTimeSeries([120, 130], [0, 0])];
    }

    public function testEmptyDistribution(): void
    {
        $distribution = new Distribution([]);

        $this->assertTrue($distribution->isEmpty());
        $this->assertSame(0.0, $distribution->min());
        $this->assertSame(0.0, $distribution->max());
        $this->assertSame(0.0, $distribution->median());
        $this->assertSame(0.0, $distribution->mode());
    }

    #[DataProvider('quantiles')]
    public function testQuantiles(float $alpha, float $expected): void
    {
        $this->assertSame($expected, new Distribution([
            10 => 1,
            20 => 5,
            30 => 2,
            40 => 2,
        ])->quantile($alpha));
    }

    /**
     * @return iterable<string, array{float, float}>
     */
    public static function quantiles(): iterable
    {
        yield 'minimum' => [0.0, 10.0];
        yield '10 percent' => [0.1, 10.0];
        yield '20 percent' => [0.2, 20.0];
        yield 'median' => [0.5, 20.0];
        yield '75 percent' => [0.75, 30.0];
        yield '80 percent' => [0.8, 30.0];
        yield '90 percent' => [0.9, 40.0];
        yield 'maximum' => [1.0, 40.0];
    }

    public function testValuesAreCountedAndMissingValuesAreIgnored(): void
    {
        $this->assertSame([
            '7.5' => 2,
            8 => 1,
        ], Distribution::fromValues(['8', 7.5, null, 7.5])->histogram());
        $this->assertTrue(Distribution::fromValues([])->isEmpty());
    }

    /**
     * @param list<float|int|null> $values
     * @param list<float|int> $time
     * @param array<int|string, float|int> $expected
     */
    #[DataProvider('timeSeries')]
    public function testValuesAreWeightedByTime(array $values, array $time, array $expected): void
    {
        $this->assertSame($expected, Distribution::fromTimeSeries($values, $time)->histogram());
    }

    /**
     * @return iterable<string, array{list<float|int|null>, list<float|int>, array<int|string, float|int>}>
     */
    public static function timeSeries(): iterable
    {
        yield 'repeated values' => [[20, 10, 15, 10], [1, 3, 10, 13], [
            10 => 5,
            15 => 7,
            20 => 1,
        ]];
        yield 'missing values' => [[null, 10, null, 20], [5, 15, 100, 110], [
            10 => 10,
            20 => 10,
        ]];
        yield 'values with decimals' => [[7.75, 7.25], [10, 20], [
            '7.25' => 10,
            '7.75' => 10,
        ]];
        yield 'time with decimals' => [[10, 20, 10], [0.5, 1.25, 1.75], [
            10 => 1.0,
            20 => 0.75,
        ]];
        yield 'same time twice' => [[10, 20], [5, 5], [
            10 => 5,
            20 => 0,
        ]];
        yield 'fewer values than time points' => [[10, 20], [1, 2, 100], [
            10 => 1,
            20 => 1,
        ]];
        yield 'no values' => [[], [1, 2], []];
    }

    /**
     * @param list<int> $values
     * @param list<int> $time
     */
    #[DataProvider('invalidTimeSeries')]
    public function testInvalidTimeSeriesAreRejected(array $values, array $time, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains($message);

        Distribution::fromTimeSeries($values, $time);
    }

    /**
     * @return iterable<string, array{list<int>, list<int>, string}>
     */
    public static function invalidTimeSeries(): iterable
    {
        yield 'no time' => [[10, 20], [], 'Time array must not be empty.'];
        yield 'not enough time points' => [[10, 20, 30], [1, 2], 'Time array must be at least as large as data array.'];
        yield 'descending time' => [[10, 20, 30], [1, 3, 2], 'Time values must be ordered ascending.'];
    }

    public function testZeroCanBeRemoved(): void
    {
        $this->assertSame([
            10 => 2,
        ], new Distribution([
            0 => 5,
            10 => 2,
        ])->withoutZero()->histogram());
    }
}
