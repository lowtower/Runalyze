<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Performance;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Performance\TsbModel;

#[Group('default')]
final class TsbModelTest extends TestCase
{
    public function testSingleWorkout(): void
    {
        $model = new TsbModel(
            [
                0 => 1000,
            ],
            42,
            7
        );

        $this->assertSame(47, $model->fitnessAt(0));
        $this->assertSame(250, $model->fatigueAt(0));
        $this->assertSame(-203, $model->performanceAt(0));
    }

    public function testSimpleExample(): void
    {
        $model = new TsbModel([
            0 => 150,
            1 => 50,
            2 => 40,
            5 => 60,
            6 => 30,
            7 => 100,
        ], 42, 7);

        $this->assertSame(7, $model->fitnessAt(0));
        $this->assertSame(38, $model->fatigueAt(0));
        $this->assertSame(-31, $model->performanceAt(0));

        $this->assertSame(9, $model->fitnessAt(1));
        $this->assertSame(10, $model->fitnessAt(2));
        $this->assertSame(10, $model->fitnessAt(3));
        $this->assertSame(9, $model->fitnessAt(4));
        $this->assertSame(12, $model->fitnessAt(5));
        $this->assertSame(13, $model->fitnessAt(6));
        $this->assertSame(17, $model->fitnessAt(7));

        $this->assertSame(41, $model->fatigueAt(1));
        $this->assertSame(40, $model->fatigueAt(2));
        $this->assertSame(30, $model->fatigueAt(3));
        $this->assertSame(23, $model->fatigueAt(4));
        $this->assertSame(32, $model->fatigueAt(5));
        $this->assertSame(32, $model->fatigueAt(6));
        $this->assertSame(49, $model->fatigueAt(7));
    }

    public function testSteadyState(): void
    {
        $model = new TsbModel(array_fill(0, 101, 50), 42, 7);

        $this->assertSame(50, $model->fitnessAt(100));
        $this->assertSame(50, $model->fatigueAt(100));

        $this->assertEqualsWithDelta(50, $model->fitnessAt(70), 2.5);
        $this->assertEqualsWithDelta(50, $model->fatigueAt(14), 2.5);

        $this->assertEqualsWithDelta(50, $model->fitnessAt(50), 5.0);
        $this->assertEqualsWithDelta(50, $model->fatigueAt(10), 5.0);

        $this->assertEqualsWithDelta(50, $model->fitnessAt(42), 7.5);
        $this->assertEqualsWithDelta(50, $model->fatigueAt(7), 7.5);
    }

    public function testFutureFitness(): void
    {
        $model = new TsbModel([
            0 => 1000,
            100 => 0,
        ], 42, 7);

        $this->assertSame(44, $model->fitnessAt(1));
        $this->assertSame(42, $model->fitnessAt(2));
        $this->assertSame(37, $model->fitnessAt(5));
        $this->assertSame(29, $model->fitnessAt(10));
        $this->assertSame(23, $model->fitnessAt(15));
        $this->assertSame(18, $model->fitnessAt(20));
        $this->assertSame(11, $model->fitnessAt(30));
        $this->assertSame(7, $model->fitnessAt(40));
        $this->assertSame(4, $model->fitnessAt(50));
        $this->assertSame(3, $model->fitnessAt(60));
        $this->assertSame(2, $model->fitnessAt(70));
        $this->assertSame(1, $model->fitnessAt(80));
        $this->assertSame(1, $model->fitnessAt(90));
        $this->assertSame(0, $model->fitnessAt(100));
    }

    public function testFutureFatigue(): void
    {
        $model = new TsbModel([
            0 => 1000,
            30 => 0,
        ], 42, 7);

        $this->assertSame(188, $model->fatigueAt(1));
        $this->assertSame(141, $model->fatigueAt(2));
        $this->assertSame(59, $model->fatigueAt(5));
        $this->assertSame(14, $model->fatigueAt(10));
        $this->assertSame(3, $model->fatigueAt(15));
        $this->assertSame(1, $model->fatigueAt(20));
        $this->assertSame(0, $model->fatigueAt(22));
    }

    public function testBadTimeConstants(): void
    {
        $model = new TsbModel([1000, 500], 14, 14);

        $this->assertEquals(0, $model->restDays(50, 100));
        $this->assertEquals(0, $model->maxTrimpToBalanced(50, 100));
    }

    public function testExtremeValuesAtBeginning(): void
    {
        $model = new TsbModel([100, 100, 100, 100, 100, 100, 100, 0, 0, 0, 0, 0, 0, 0], 42, 7);

        $days = range(0, 13);

        $this->assertSame([5, 9, 13, 17, 21, 25, 28, 27, 26, 25, 23, 22, 21, 20], array_map($model->fitnessAt(...), $days));
        $this->assertSame([25, 44, 58, 68, 76, 82, 87, 65, 49, 37, 27, 21, 15, 12], array_map($model->fatigueAt(...), $days));
        $this->assertSame([-20, -35, -44, -51, -55, -57, -58, -38, -23, -12, -4, 2, 6, 9], array_map($model->performanceAt(...), $days));
    }

    #[DataProvider('restDays')]
    public function testRestDays(float $ctl, float $atl, int $atlDays, float $expected): void
    {
        $this->assertEqualsWithDelta($expected, new TsbModel([], 42, $atlDays)->restDays($ctl, $atl), 0.01);
    }

    /**
     * @return iterable<string, array{float, float, int, float}>
     */
    public static function restDays(): iterable
    {
        yield 'fatigued' => [50.0, 100.0, 7, 2.89];
        yield 'rested' => [100.0, 50.0, 7, 0.0];
        yield 'without fatigue' => [50.0, 0.0, 7, 0.0];
        yield 'fatigue of a single day' => [50.0, 100.0, 1, 0.0];
    }

    public function testMaximalTrimpKeepsTheBalance(): void
    {
        $this->assertEqualsWithDelta(245.71, new TsbModel([])->maxTrimpToBalanced(100.0, 50.0), 0.01);
    }
}
