<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Math;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Math\MovingAverage;

#[Group('default')]
final class MovingAverageTest extends TestCase
{
    /**
     * @param list<int|null> $values
     * @param list<float> $index
     * @param list<float> $expected
     */
    #[DataProvider('cumulativeAverages')]
    public function testCumulativeAverage(array $values, array $index, array $expected): void
    {
        $this->assertEqualsWithDelta($expected, MovingAverage::cumulative($values, $index), 0.0001);
    }

    /**
     * @return iterable<string, array{list<int|null>, list<float>, list<float>}>
     */
    public static function cumulativeAverages(): iterable
    {
        yield 'equidistant values' => [[5, 3, 4, 8, 10, 6, -1], [], [5.0, 4.0, 4.0, 5.0, 6.0, 6.0, 5.0]];
        yield 'weighted by distance' => [[6, 12, 14, 15], [1.0, 3.0, 4.0, 8.0], [6.0, 10.0, 11.0, 13.0]];
        yield 'start without distance' => [[6, 12], [0.0, 2.0], [0.0, 12.0]];
        yield 'missing value' => [[6, null], [1.0, 2.0], [6.0, 3.0]];
        yield 'no values' => [[], [], []];
    }

    public function testCumulativeAverageRejectsAnIndexOfAnotherSize(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Index data must be of same length as provided data.');

        MovingAverage::cumulative([1, 2, 3], [1, 2]);
    }

    /**
     * @param list<int> $values
     * @param list<float> $expected
     */
    #[DataProvider('centeredAverages')]
    public function testCenteredAverage(array $values, int $radius, array $expected): void
    {
        $this->assertSame($expected, MovingAverage::centered($values, $radius));
    }

    /**
     * @return iterable<string, array{list<int>, int, list<float>}>
     */
    public static function centeredAverages(): iterable
    {
        yield 'two neighbours on each side' => [[10, 20, 30, 20, 30, 50, 40, 50], 2, [16.0, 18.0, 22.0, 30.0, 34.0, 38.0, 44.0, 48.0]];
        yield 'radius larger than the series' => [[0, 7], 3, [3.0, 4.0]];
        yield 'no neighbours' => [[10, 20], 0, [10.0, 20.0]];
        yield 'no values' => [[], 2, []];
    }
}
