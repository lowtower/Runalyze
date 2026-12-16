<?php

declare(strict_types=1);

namespace Runalyze\Calculation\Elevation;

use PHPUnit\Framework\Attributes\Group;
use Runalyze\Parameter\Application\ElevationMethod;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class CalculatorTest extends \PHPUnit\Framework\TestCase
{
    public function testEmptyArray(): void
    {
        $Calculator = new Calculator([], new ElevationMethod(new FakeTranslator()), 3);
        $Calculator->calculate();

        $this->assertSame(0, $Calculator->totalElevation());
        $this->assertSame(0, $Calculator->elevationUp());
        $this->assertSame(0, $Calculator->elevationDown());
    }

    public function testValuesSimple(): void
    {
        $Method = new ElevationMethod(new FakeTranslator());
        $Method->set(ElevationMethod::NONE);

        $Calc = new Calculator([0, 10, 17, 14, 20, 3, 11, 0], $Method, 0);
        $Calc->calculate();

        $this->assertSame(31, $Calc->totalElevation());
        $this->assertSame(31, $Calc->elevationUp());
        $this->assertSame(31, $Calc->elevationDown());
    }

    public function testValuesOnlyUp(): void
    {
        $Method = new ElevationMethod(new FakeTranslator());
        $Method->set(ElevationMethod::NONE);

        $Calc = new Calculator([0, 10, 17, 20, 35], $Method, 0);
        $Calc->calculate();

        $this->assertSame(35, $Calc->totalElevation());
        $this->assertSame(35, $Calc->elevationUp());
        $this->assertSame(0, $Calc->elevationDown());
    }

    public function testValuesOnlyDown(): void
    {
        $Method = new ElevationMethod(new FakeTranslator());
        $Method->set(ElevationMethod::NONE);

        $Calc = new Calculator([0, -10, -17, -20, -35], $Method, 0);
        $Calc->calculate();

        $this->assertSame(35, $Calc->totalElevation());
        $this->assertSame(0, $Calc->elevationUp());
        $this->assertSame(35, $Calc->elevationDown());
    }

    public function testAlgorithmTreshold(): void
    {
        $Method = new ElevationMethod(new FakeTranslator());
        $Method->set(ElevationMethod::THRESHOLD);

        $Calc = new Calculator([0, 2, 4, 6, 5, 7, 4, 8, 10, 0], $Method, 2);
        $Calc->calculate();

        $this->assertSame(10, $Calc->totalElevation());
        $this->assertSame(10, $Calc->elevationUp());
        $this->assertSame(10, $Calc->elevationDown());
    }

    public function testAlgorithmDouglasPeucker(): void
    {
        $Method = new ElevationMethod(new FakeTranslator());
        $Method->set(ElevationMethod::DOUGLAS_PEUCKER);

        $Calc = new Calculator([0, 2, 4, 6, 5, 7, 4, 8, 10, 0], $Method, 2);
        $Calc->calculate();

        $this->assertSame(13, $Calc->totalElevation());
        $this->assertSame(13, $Calc->elevationUp());
        $this->assertSame(13, $Calc->elevationDown());
    }
}
