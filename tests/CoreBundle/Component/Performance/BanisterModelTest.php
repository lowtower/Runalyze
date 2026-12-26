<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Performance;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Performance\BanisterModel;

#[Group('default')]
final class BanisterModelTest extends TestCase
{
    public function testSingleWorkout(): void
    {
        $model = new BanisterModel([
            0 => 1000,
        ], 42, 7, 2);

        $this->assertSame(1000, $model->fitnessAt(0));
        $this->assertSame(1000, $model->fatigueAt(0));
        $this->assertSame(-1000, $model->performanceAt(0));
    }

    public function testSimpleExample(): void
    {
        $model = new BanisterModel([
            0 => 150,
            1 => 50,
            2 => 40,
            5 => 60,
            6 => 30,
            7 => 100,
        ], 42, 7, 2);

        $this->assertSame(196, $model->fitnessAt(1));
        $this->assertSame(180, $model->fatigueAt(1));
        $this->assertSame(-164, $model->performanceAt(1));

        $this->assertSame(232, $model->fitnessAt(2));
        $this->assertSame(226, $model->fitnessAt(3));
        $this->assertSame(221, $model->fitnessAt(4));
        $this->assertSame(276, $model->fitnessAt(5));
        $this->assertSame(299, $model->fitnessAt(6));
        $this->assertSame(392, $model->fitnessAt(7));

        $this->assertSame(196, $model->fatigueAt(2));
        $this->assertSame(170, $model->fatigueAt(3));
        $this->assertSame(147, $model->fatigueAt(4));
        $this->assertSame(188, $model->fatigueAt(5));
        $this->assertSame(193, $model->fatigueAt(6));
        $this->assertSame(267, $model->fatigueAt(7));
    }

    public function testNoSteadyState(): void
    {
        $model = new BanisterModel(array_fill(0, 51, 100), 42, 7, 2);

        $this->assertSame(979, $model->fitnessAt(10));
        $this->assertSame(1672, $model->fitnessAt(20));
        $this->assertSame(2219, $model->fitnessAt(30));
        $this->assertSame(2649, $model->fitnessAt(40));
        $this->assertSame(2988, $model->fitnessAt(50));

        $this->assertSame(595, $model->fatigueAt(10));
        $this->assertSame(714, $model->fatigueAt(20));
        $this->assertSame(742, $model->fatigueAt(30));
        $this->assertSame(749, $model->fatigueAt(40));
        $this->assertSame(751, $model->fatigueAt(50));
    }

    public function testFutureFitness(): void
    {
        $model = new BanisterModel([
            0 => 1000,
            100 => 0,
        ], 42, 7, 2);

        $this->assertSame(976, $model->fitnessAt(1));
        $this->assertSame(788, $model->fitnessAt(10));
        $this->assertSame(551, $model->fitnessAt(25));
        $this->assertSame(304, $model->fitnessAt(50));
        $this->assertSame(168, $model->fitnessAt(75));
        $this->assertSame(92, $model->fitnessAt(100));
    }

    public function testFutureFatigue(): void
    {
        $model = new BanisterModel([
            0 => 1000,
            30 => 0,
        ], 42, 7, 2);

        $this->assertSame(867, $model->fatigueAt(1));
        $this->assertSame(490, $model->fatigueAt(5));
        $this->assertSame(240, $model->fatigueAt(10));
        $this->assertSame(117, $model->fatigueAt(15));
        $this->assertSame(57, $model->fatigueAt(20));
        $this->assertSame(28, $model->fatigueAt(25));
    }
}
