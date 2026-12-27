<?php

declare(strict_types=1);

namespace App\Tests\Bridge\Activity\Calculation;

use App\Bridge\Activity\Calculation\GradientCalculator;
use App\Entity\Route;
use App\Entity\Trackdata;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class GradientCalculatorTest extends TestCase
{
    /**
     * @param list<float|int|null> $elevations
     * @param list<float|int|null> $distances
     * @param list<float> $expected
     */
    #[DataProvider('profiles')]
    public function testGradientInPercent(array $elevations, array $distances, array $expected): void
    {
        $this->assertEqualsWithDelta($expected, new GradientCalculator()->calculate($elevations, $distances, 0), 0.0001);
    }

    /**
     * @return iterable<string, array{list<float|int|null>, list<float|int|null>, list<float>}>
     */
    public static function profiles(): iterable
    {
        yield 'no points' => [[], [], []];
        yield 'one point' => [[100], [0.0], [0.0]];
        yield 'flat' => [[100, 100, 100], [0.0, 1.0, 3.0], [0.0, 0.0, 0.0]];
        yield 'uneven distances' => [[100, 150, 250], [1.0, 2.0, 2.5], [5.0, 5.0, 20.0]];
        yield 'up and down' => [[10, 20, 40, 10], [0, 1, 2, 4], [1.0, 1.0, 2.0, -1.5]];
        yield 'standing still keeps the gradient' => [[10, 20, 30, 30, 30], [1.0, 2.0, 2.0, 3.0, 3.0], [1.0, 1.0, 1.0, 0.0, 0.0]];
        yield 'standing still at the start' => [[10, 20, 40, 80, 100], [1.0, 1.0, 1.0, 2.0, 3.0], [0.0, 0.0, 0.0, 4.0, 2.0]];
        yield 'measurement errors are limited' => [[0, 5000, 0], [0.0, 1.0, 2.0], [100.0, 100.0, -100.0]];
        yield 'gap on a flat section' => [[500, null, 500], [0.0, 1.0, 2.0], [0.0, 0.0, 0.0]];
        yield 'gap on a climb with uneven distances' => [[500, null, null, 540], [0.0, 1.0, 3.0, 4.0], [1.0, 1.0, 1.0, 1.0]];
        yield 'gap after a known section' => [[500, 520, null, 580], [1.0, 2.0, 3.0, 5.0], [2.0, 2.0, 2.0, 2.0]];
        yield 'gap at the start' => [[null, null, 500, 520], [0.0, 1.0, 2.0, 3.0], [0.0, 0.0, 0.0, 2.0]];
        yield 'gap at the end' => [[500, 520, null, null], [0.0, 1.0, 2.0, 3.0], [2.0, 2.0, 0.0, 0.0]];
        yield 'gap while standing still' => [[500, null, 500, 510], [1.0, 1.0, 1.0, 2.0], [0.0, 0.0, 0.0, 1.0]];
        yield 'no known elevation' => [[null, null, null], [0.0, 1.0, 2.0], [0.0, 0.0, 0.0]];
    }

    public function testElevationIsSmoothed(): void
    {
        $gradient = new GradientCalculator()->calculate(
            [10, 20, 50, 40, 75, 100, 150, 120, 125, 110],
            [1, 2, 3, 4, 5, 6, 7, 8, 9, 10],
            2
        );

        $this->assertEqualsWithDelta([0.6, 0.6, 1.3, 1.8, 2.6, 1.4, 1.7, 0.7, 0.2, -0.8], $gradient, 0.0001);
    }

    public function testGapDoesNotDistortTheSmoothedGradient(): void
    {
        $gradient = new GradientCalculator()->calculate([null, 500, 500, null, 500, 500], [0.0, 1.0, 2.0, 3.0, 4.0, 5.0]);

        $this->assertSame([0.0, 0.0, 0.0, 0.0, 0.0, 0.0], $gradient);
    }

    public function testDifferentNumbersOfPointsAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Input arrays must be of same size.');

        new GradientCalculator()->calculate([100, 105, 110], [1.0, 2.0]);
    }

    public function testGradientOfAnActivityIsSmoothedOverTenPointsOnEachSide(): void
    {
        $trackdata = new Trackdata();
        $trackdata->setDistance([0.0, 1.0]);

        new GradientCalculator()->calculateFor($trackdata, new Route()->setElevationsOriginal([0, 210]));

        $this->assertEqualsWithDelta([1.0, 1.0], $trackdata->getGradient(), 0.0001);
    }

    /**
     * @param list<int>|null $elevations
     * @param list<float>|null $distances
     */
    #[DataProvider('incompleteActivities')]
    public function testActivityWithoutElevationOrDistanceHasNoGradient(?array $elevations, ?array $distances): void
    {
        $trackdata = $this->createMock(Trackdata::class);
        $trackdata->method('getDistance')->willReturn($distances);
        $trackdata->expects($this->once())->method('setGradient')->with(null);

        new GradientCalculator()->calculateFor($trackdata, new Route()->setElevationsOriginal($elevations));
    }

    /**
     * @return iterable<string, array{list<int>|null, list<float>|null}>
     */
    public static function incompleteActivities(): iterable
    {
        yield 'no elevations' => [null, [0.0, 1.0]];
        yield 'no distances' => [[100, 110], null];
        yield 'empty distances' => [[100, 110], []];
    }
}
