<?php

declare(strict_types=1);

namespace Runalyze\Calculation\Math\MovingAverage;

final class AbstractMovingAverage_MockTester extends AbstractMovingAverage
{
    public function calculateWithIndexData(): void
    {
        $this->MovingAverage = array_map(floatval(...), $this->IndexData);
    }

    public function calculateWithoutIndexData(): void
    {
        $this->MovingAverage = array_map(floatval(...), $this->Data);
    }
}

final class AbstractMovingAverageTest extends \PHPUnit\Framework\TestCase
{
    public function testWrongConstruction(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new AbstractMovingAverage_MockTester([1, 2, 3], [1, 2]);
    }

    public function testWithIndexData(): void
    {
        $Object = new AbstractMovingAverage_MockTester([1, 2, 3], [10, 20, 30]);
        $Object->calculate();

        $this->assertEquals([10, 20, 30], $Object->movingAverage());
    }

    public function testWithNonAscendingIndexData(): void
    {
        $Object = new AbstractMovingAverage_MockTester([1, 2, 3], [10, 10, 10], false);
        $Object->calculate();

        $this->assertEquals([10, 20, 30], $Object->movingAverage());
    }

    public function testWithoutIndexData(): void
    {
        $Object = new AbstractMovingAverage_MockTester([1, 2, 3]);
        $Object->calculate();

        $this->assertEquals([1, 2, 3], $Object->movingAverage());
    }
}
