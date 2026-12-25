<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Bridge\Activity\Calculation;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\RamerDouglasPeucker;

#[Group('default')]
final class RamerDouglasPeuckerTest extends TestCase
{
    public function testSimpleArrayWithEpsilonEqualsZero(): void
    {
        $indices = new RamerDouglasPeucker()->reduce(
            range(0, 9 * 50, 50),
            [0, 2, 4, 6, 5, 7, 4, 8, 10, 0],
            0.0
        );

        $this->assertSame([0, 3, 4, 5, 6, 7, 8, 9], $indices);
    }

    public function testSimpleArrayWithEpsilonEqualsOne(): void
    {
        $indices = new RamerDouglasPeucker()->reduce(
            range(0, 9 * 50, 50),
            [0, 2, 4, 6, 5, 7, 4, 8, 10, 0],
            1.0
        );

        $this->assertSame([0, 3, 4, 5, 6, 8, 9], $indices);
    }

    public function testSimpleArrayWithEpsilonEqualsTwo(): void
    {
        $indices = new RamerDouglasPeucker()->reduce(
            range(0, 9 * 50, 50),
            [0, 2, 4, 6, 5, 7, 4, 8, 10, 0],
            2.0
        );

        $this->assertSame([0, 3, 5, 6, 8, 9], $indices);
    }

    public function testMoreComplicatedExample(): void
    {
        $indices = new RamerDouglasPeucker()->reduce(
            range(0, 20 * 50, 50),
            [0, 2, 4, 6, 15, 27, 25, 18, 13, 58, 95, 94, 91, 100, 105, 127, 15, 125, 67, 65, 0],
            10.0
        );

        $this->assertSame([0, 3, 5, 8, 10, 12, 15, 16, 17, 18, 19, 20], $indices);
    }

    /**
     * @param list<float> $x
     * @param list<float> $y
     */
    #[DataProvider('pointsWithDistanceFive')]
    public function testDistanceToTheLineDecidesWhetherAPointIsKept(array $x, array $y): void
    {
        $algorithm = new RamerDouglasPeucker();

        $this->assertSame([0, 1, 2], $algorithm->reduce($x, $y, 4.99));
        $this->assertSame([0, 2], $algorithm->reduce($x, $y, 5.01));
    }

    /**
     * @return iterable<string, array{list<float>, list<float>}>
     */
    public static function pointsWithDistanceFive(): iterable
    {
        yield 'next to the line' => [[0.0, 5.0, 10.0], [0.0, 5.0, 0.0]];
        yield 'next to a sloping line' => [[0.0, 1.0, 8.0], [0.0, 7.0, 6.0]];
        yield 'before the line' => [[0.0, -5.0, 10.0], [0.0, 0.0, 0.0]];
        yield 'behind the line' => [[0.0, 15.0, 10.0], [0.0, 0.0, 0.0]];
        yield 'identical end points' => [[0.0, 3.0, 0.0], [0.0, 4.0, 0.0]];
    }

    public function testSinglePoint(): void
    {
        $this->assertSame([0, 0], new RamerDouglasPeucker()->reduce([1.0], [1.0], 1.0));
    }

    public function testArraysMustNotBeEmpty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Arrays must not be empty.');

        new RamerDouglasPeucker()->reduce([], [], 1.0);
    }

    public function testArraysMustHaveSameSize(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Arrays must be of same size.');

        new RamerDouglasPeucker()->reduce(
            [0, 1, 2],
            [0, 1],
            1.0
        );
    }
}
