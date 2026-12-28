<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity;

use App\Component\Activity\Elevation\Strategy\NoSmoothing;
use App\Component\Activity\Elevation\Strategy\ReumannWitkam;
use App\Component\Activity\Elevation\Strategy\Threshold;
use App\Component\Activity\ElevationProfileCalculator;
use App\Component\Configuration\Parameter\ElevationMethod;
use App\Tests\Fake\FakeTranslator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use TypeError;

#[Group('default')]
final class ElevationProfileCalculatorTest extends TestCase
{
    public function testEmptyArray(): void
    {
        $Calculator = new ElevationProfileCalculator([], new ElevationMethod(new FakeTranslator()), 3);
        $Calculator->calculate();

        $this->assertSame(0, $Calculator->totalElevation());
        $this->assertSame(0, $Calculator->elevationUp());
        $this->assertSame(0, $Calculator->elevationDown());
    }

    public function testValuesSimple(): void
    {
        $Method = new ElevationMethod(new FakeTranslator());
        $Method->set(ElevationMethod::NONE);

        $Calc = new ElevationProfileCalculator([0, 10, 17, 14, 20, 3, 11, 0], $Method, 0);
        $Calc->calculate();

        $this->assertSame(31, $Calc->totalElevation());
        $this->assertSame(31, $Calc->elevationUp());
        $this->assertSame(31, $Calc->elevationDown());
    }

    public function testValuesOnlyUp(): void
    {
        $Method = new ElevationMethod(new FakeTranslator());
        $Method->set(ElevationMethod::NONE);

        $Calc = new ElevationProfileCalculator([0, 10, 17, 20, 35], $Method, 0);
        $Calc->calculate();

        $this->assertSame(35, $Calc->totalElevation());
        $this->assertSame(35, $Calc->elevationUp());
        $this->assertSame(0, $Calc->elevationDown());
    }

    public function testValuesOnlyDown(): void
    {
        $Method = new ElevationMethod(new FakeTranslator());
        $Method->set(ElevationMethod::NONE);

        $Calc = new ElevationProfileCalculator([0, -10, -17, -20, -35], $Method, 0);
        $Calc->calculate();

        $this->assertSame(35, $Calc->totalElevation());
        $this->assertSame(0, $Calc->elevationUp());
        $this->assertSame(35, $Calc->elevationDown());
    }

    #[TestWith([ElevationMethod::NONE])]
    #[TestWith([ElevationMethod::THRESHOLD])]
    #[TestWith([ElevationMethod::DOUGLAS_PEUCKER])]
    #[TestWith([ElevationMethod::REUMANN_WITKAM])]
    public function testUnknownPointsDoNotCountAsSeaLevel(string $algorithm): void
    {
        $method = new ElevationMethod(new FakeTranslator());
        $method->set($algorithm);

        $calculator = new ElevationProfileCalculator([null, 500, null, null, 510, null, 495, null], $method, 1);
        $calculator->calculate();

        $this->assertSame(15, $calculator->totalElevation());
        $this->assertSame(10, $calculator->elevationUp());
        $this->assertSame(15, $calculator->elevationDown());
    }

    public function testOnlyUnknownPointsHaveNoElevation(): void
    {
        $calculator = new ElevationProfileCalculator([null, null, null], new ElevationMethod(new FakeTranslator()), 3);
        $calculator->calculate();

        $this->assertSame(0, $calculator->totalElevation());
    }

    public function testAlgorithmThreshold(): void
    {
        $Method = new ElevationMethod(new FakeTranslator());
        $Method->set(ElevationMethod::THRESHOLD);

        $Calc = new ElevationProfileCalculator([0, 2, 4, 6, 5, 7, 4, 8, 10, 0], $Method, 2);
        $Calc->calculate();

        $this->assertSame(10, $Calc->totalElevation());
        $this->assertSame(10, $Calc->elevationUp());
        $this->assertSame(10, $Calc->elevationDown());
    }

    public function testAlgorithmDouglasPeucker(): void
    {
        $Method = new ElevationMethod(new FakeTranslator());
        $Method->set(ElevationMethod::DOUGLAS_PEUCKER);

        $Calc = new ElevationProfileCalculator([0, 2, 4, 6, 5, 7, 4, 8, 10, 0], $Method, 2);
        $Calc->calculate();

        $this->assertSame(13, $Calc->totalElevation());
        $this->assertSame(13, $Calc->elevationUp());
        $this->assertSame(13, $Calc->elevationDown());
    }

    public function testExplicitMethodAndThresholdCanBeChanged(): void
    {
        $translator = new FakeTranslator();
        $method = new ElevationMethod($translator);
        $method->set(ElevationMethod::NONE);

        $calculator = new ElevationProfileCalculator([0, 2, 0], $method, 3);
        $calculator->calculate();

        $this->assertSame(2, $calculator->elevationUp());
        $this->assertSame(2, $calculator->elevationDown());
        $this->assertInstanceOf(NoSmoothing::class, $calculator->strategy());

        $thresholdMethod = new ElevationMethod($translator);
        $thresholdMethod->set(ElevationMethod::THRESHOLD);
        $calculator->setMethod($thresholdMethod);
        $calculator->calculate();

        $this->assertSame(0, $calculator->totalElevation());
        $this->assertInstanceOf(Threshold::class, $calculator->strategy());

        $calculator->setThreshold(1);
        $calculator->calculate();

        $this->assertSame(2, $calculator->totalElevation());
    }

    public function testFractionalElevationsRetainIntegerTotals(): void
    {
        $method = new ElevationMethod(new FakeTranslator());
        $method->set(ElevationMethod::NONE);

        $calculator = new ElevationProfileCalculator([100.0, 102.75, 100.5], $method, 0);
        $calculator->calculate();

        $this->assertSame(2, $calculator->elevationUp());
        $this->assertSame(2, $calculator->elevationDown());
        $this->assertSame(2, $calculator->totalElevation());
    }

    public function testStrategyIsUnavailableBeforeCalculation(): void
    {
        $calculator = new ElevationProfileCalculator([], new ElevationMethod(new FakeTranslator()), 3);

        $this->expectException(TypeError::class);
        $calculator->strategy();
    }

    public function testNoSmoothingPreservesMeasurementsAndIndices(): void
    {
        $strategy = new NoSmoothing([100, null, 102.5]);
        $this->assertSame([], $strategy->smoothedData());
        $this->assertSame([], $strategy->smoothingIndices());

        $strategy->runSmoothing();

        $this->assertSame([100, null, 102.5], $strategy->smoothedData());
        $this->assertSame([0, 1, 2], $strategy->smoothingIndices());
    }

    public function testAllSupportedMethodsAcceptNumericStringsFromLegacyProfiles(): void
    {
        foreach ([ElevationMethod::NONE, ElevationMethod::THRESHOLD, ElevationMethod::DOUGLAS_PEUCKER, ElevationMethod::REUMANN_WITKAM] as $algorithm) {
            $method = new ElevationMethod(new FakeTranslator());
            $method->set($algorithm);

            $calculator = new ElevationProfileCalculator(['100.5', '120.5', '101.5'], $method, 0);
            $calculator->calculate();

            $this->assertSame(20, $calculator->elevationUp());
            $this->assertSame(19, $calculator->elevationDown());
            $this->assertSame(20, $calculator->totalElevation());
        }
    }

    public function testReumannWitkamUsesConfiguredThreshold(): void
    {
        $method = new ElevationMethod(new FakeTranslator());
        $method->set(ElevationMethod::REUMANN_WITKAM);

        $calculator = new ElevationProfileCalculator([0, 0, 2, 0], $method, 2);
        $calculator->calculate();

        $this->assertInstanceOf(ReumannWitkam::class, $calculator->strategy());
        $this->assertSame(0, $calculator->elevationUp());
        $this->assertSame(0, $calculator->elevationDown());

        $calculator->setThreshold(1);
        $calculator->calculate();

        $this->assertSame(2, $calculator->elevationUp());
        $this->assertSame(2, $calculator->elevationDown());
        $this->assertSame(2, $calculator->totalElevation());
    }
}
