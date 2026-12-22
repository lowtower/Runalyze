<?php

declare(strict_types=1);

namespace Runalyze\Calculation\Route;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Runalyze\Calculation\Math\MovingAverage\Kernel;
use Runalyze\Model;

#[Group('default')]
final class GradientTest extends \PHPUnit\Framework\TestCase
{
    public function testWithoutInputData(): void
    {
        $gradient = new Gradient();
        $gradient->calculate();

        $this->assertEmpty($gradient->getSeries());
    }

    public function testWithUnbalancedInputData(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Gradient(
            [100, 105, 110],
            [1.0, 2.0, 3.0, 4.0]
        );
    }

    public function testWithEmptyTrackdata(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $gradient = new Gradient();
        $gradient->setDataFrom(
            new Model\Route\Entity([
                Model\Route\Entity::ELEVATIONS_ORIGINAL => [100, 105, 110],
            ]),
            new Model\Trackdata\Entity()
        );
    }

    public function testWithDataFromModel(): void
    {
        $gradient = new Gradient();
        $gradient->setDataFrom(
            new Model\Route\Entity([
                Model\Route\Entity::ELEVATIONS_ORIGINAL => [100, 150, 250],
            ]),
            new Model\Trackdata\Entity([
                Model\Trackdata\Entity::DISTANCE => [1.0, 2.0, 2.5],
            ])
        );
        $gradient->calculate();

        $this->assertEquals(
            [5.0, 5.0, 20.0],
            $gradient->getSeries()
        );
    }

    public function testWithDataFromSetter(): void
    {
        $gradient = new Gradient();
        $gradient->setData(
            [10, 75, 100],
            [1.0, 2.0, 4.0]
        );
        $gradient->calculate();

        $this->assertEquals(
            [6.5, 6.5, 1.25],
            $gradient->getSeries()
        );
    }

    public function testWithKernel(): void
    {
        $gradient = new Gradient(
            [10, 20, 50, 40, 75, 100, 150, 120, 125, 110],
            [1, 2, 3, 4, 5, 6, 7, 8, 9, 10]
        );
        $gradient->setMovingAverageKernel(new Kernel\Uniform(4));
        $gradient->calculate();

        $this->assertEquals(
            [0.6, 0.6, 1.3, 1.8, 2.6, 1.4, 1.7, 0.7, 0.2, -0.8],
            $gradient->getSeries()
        );
    }

    /**
     * @param list<int|null> $elevations
     * @param list<float|null> $distances
     * @param list<float> $expected
     */
    #[DataProvider('profilesWithMissingElevations')]
    public function testMissingElevationsAreInterpolated(array $elevations, array $distances, array $expected): void
    {
        $gradient = new Gradient($elevations, $distances);
        $gradient->calculate();

        $this->assertEqualsWithDelta($expected, $gradient->getSeries(), 0.0001);
    }

    /**
     * @return iterable<string, array{list<int|null>, list<float|null>, list<float>}>
     */
    public static function profilesWithMissingElevations(): iterable
    {
        yield 'gap on a flat section' => [[500, null, 500], [0.0, 1.0, 2.0], [0.0, 0.0, 0.0]];
        yield 'gap on a climb with uneven distances' => [[500, null, null, 540], [0.0, 1.0, 3.0, 4.0], [1.0, 1.0, 1.0, 1.0]];
        yield 'gap at the start' => [[null, null, 500, 520], [0.0, 1.0, 2.0, 3.0], [0.0, 0.0, 0.0, 2.0]];
        yield 'gap at the end' => [[500, 520, null, null], [0.0, 1.0, 2.0, 3.0], [2.0, 2.0, 0.0, 0.0]];
        yield 'gap while standing still' => [[500, null, 500, 510], [1.0, 1.0, 1.0, 2.0], [0.0, 0.0, 0.0, 1.0]];
        yield 'no known elevation' => [[null, null, null], [0.0, 1.0, 2.0], [0.0, 0.0, 0.0]];
    }

    public function testGapDoesNotDistortTheSmoothedGradient(): void
    {
        $gradient = new Gradient([null, 500, 500, null, 500, 500], [0.0, 1.0, 2.0, 3.0, 4.0, 5.0]);
        $gradient->setMovingAverageKernel(new Kernel\Uniform(4));
        $gradient->calculate();

        $this->assertEqualsWithDelta([0.0, 0.0, 0.0, 0.0, 0.0, 0.0], $gradient->getSeries(), 0.0001);
    }
}
