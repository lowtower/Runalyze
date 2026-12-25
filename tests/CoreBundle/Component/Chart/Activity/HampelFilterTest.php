<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Chart\Activity;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\HampelFilter;

#[Group('default')]
final class HampelFilterTest extends TestCase
{
    /**
     * @param list<float|null> $values
     * @param list<float|null> $expected
     */
    #[DataProvider('series')]
    public function testFilter(array $values, array $expected): void
    {
        $this->assertSame($expected, new HampelFilter()->filter($values));
    }

    /**
     * @return iterable<string, array{list<float|null>, list<float|null>}>
     */
    public static function series(): iterable
    {
        yield 'empty' => [[], []];
        yield 'only unknown values' => [[null, null], [null, null]];
        yield 'too short to detect outliers' => [[1.0, 100.0], [1.0, 100.0]];
        yield 'regular variation' => [[5.0, 6.0, 5.0, 7.0, 6.0, 5.0, 6.0], [5.0, 6.0, 5.0, 7.0, 6.0, 5.0, 6.0]];
        yield 'single peak' => [[5.0, 6.0, 5.0, 90.0, 6.0, 5.0, 6.0], [5.0, 6.0, 5.0, 6.0, 6.0, 5.0, 6.0]];
        yield 'peaks at both ends' => [[90.0, 5.0, 6.0, 5.0, 6.0, 5.0, 0.0], [5.5, 5.0, 6.0, 5.0, 6.0, 5.0, 5.0]];
        yield 'peak next to unknown values' => [[5.0, 6.0, null, 90.0, null, 5.0, 6.0], [5.0, 6.0, null, 6.0, null, 5.0, 6.0]];
        yield 'lasting change' => [
            [5.0, 5.0, 5.0, 5.0, 9.0, 9.0, 9.0, 9.0],
            [5.0, 5.0, 5.0, 5.0, 9.0, 9.0, 9.0, 9.0],
        ];
        yield 'peak late in a rising series' => [
            [1.0, 2.0, 3.0, 4.0, 5.0, 6.0, 7.0, 8.0, 90.0, 10.0, 11.0, 12.0],
            [1.0, 2.0, 3.0, 4.0, 5.0, 6.0, 7.0, 8.0, 10.0, 10.0, 11.0, 12.0],
        ];
    }

    public function testNeighboursAreRequired(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new HampelFilter(0);
    }
}
