<?php

declare(strict_types=1);

namespace Runalyze\Tests\Sports\Performance\Model;

use Runalyze\Sports\Performance\Model\AbstractModel;

final class AbstractModel_MockTesterFilled extends AbstractModel
{
    protected function prepareArrays(): void {}

    protected function finishArrays(): void {}

    protected function calculateArrays(): void
    {
        $this->Fitness = [
            -1 => 10,
            0 => 15,
            1 => 20,
        ];
        $this->Fatigue = [
            -1 => 15,
            0 => 20,
            1 => 15,
        ];
        $this->Performance = [
            -1 => -10,
            0 => -10,
            1 => 0,
        ];
    }
}

final class AbstractModel_MockTesterEmpty extends AbstractModel
{
    protected function calculateArrays(): void
    {
        foreach (range($this->RangeStart, $this->RangeEnd) as $i) {
            $this->Fitness[$i] = 0;
            $this->Fatigue[$i] = 0;
            $this->Performance[$i] = 0;
        }
    }
}

final class AbstractModelTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var AbstractModel
     */
    protected $object;

    protected function setUp(): void
    {
        $this->object = new AbstractModel_MockTesterFilled([]);
        $this->object->calculate();
    }

    public function testRange(): void
    {
        $Model = new AbstractModel_MockTesterEmpty([]);
        $Model->setRange(-3, 4);
        $Model->calculate();

        for ($i = -3; $i <= 4; ++$i) {
            $this->assertSame(0, $Model->fitnessAt($i));
            $this->assertSame(0, $Model->fatigueAt($i));
            $this->assertSame(0, $Model->performanceAt($i));
        }
    }

    public function testFitnessAt(): void
    {
        $this->assertEquals(10, $this->object->fitnessAt(-1));
        $this->assertEquals(15, $this->object->fitnessAt(0));
        $this->assertEquals(20, $this->object->fitnessAt(+1));
    }

    public function testFatigueAt(): void
    {
        $this->assertEquals(15, $this->object->fatigueAt(-1));
        $this->assertEquals(20, $this->object->fatigueAt(0));
        $this->assertEquals(15, $this->object->fatigueAt(+1));
    }

    public function testPerformanceAt(): void
    {
        $this->assertEquals(-10, $this->object->performanceAt(-1));
        $this->assertEquals(-10, $this->object->performanceAt(0));
        $this->assertEquals(0, $this->object->performanceAt(+1));
    }

    public function testMaximalValues(): void
    {
        $this->assertEquals(20, $this->object->maxFitness());
        $this->assertEquals(20, $this->object->maxFatigue());
    }

    public function testExtremeValuesAreZeroBeforeCalculation(): void
    {
        $model = new AbstractModel_MockTesterFilled([]);

        $this->assertSame(0, $model->maxFitness());
        $this->assertSame(0, $model->maxFatigue());
    }
}
