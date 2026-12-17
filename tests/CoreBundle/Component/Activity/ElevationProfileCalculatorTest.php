<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\ElevationProfileCalculator;
use Runalyze\Calculation\Elevation\Calculator as LegacyCalculator;
use Runalyze\Calculation\Elevation\Strategy\NoSmoothing;
use Runalyze\Calculation\Elevation\Strategy\Threshold;
use Runalyze\Configuration;
use Runalyze\Parameter\Application\ElevationMethod;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyStateFixture;
use Runalyze\Translation\TranslatorRegistry;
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

    public function testExplicitMethodAndThresholdCanBeChangedWithoutLegacyState(): void
    {
        new LegacyStateFixture()->run(function (): void {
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
            $this->assertFalse(TranslatorRegistry::has());
        });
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

    public function testLegacyFallbackRemainsCompatibleWithExplicitSettings(): void
    {
        $translator = new FakeTranslator();

        new LegacyStateFixture()->run(function () use ($translator): void {
            Configuration::ActivityView($translator)->setValues([
                'ELEVATION_METHOD' => ElevationMethod::NONE,
                'ELEVATION_TRESHOLD' => '2',
            ]);

            $legacyCalculator = new LegacyCalculator([0, 2, 0], translator: $translator);
            $legacyCalculator->calculate();

            $this->assertSame(2, $legacyCalculator->totalElevation());

            $method = new ElevationMethod($translator);
            $method->set(ElevationMethod::THRESHOLD);

            $legacyCalculator = new LegacyCalculator([0, 2, 0], $method, translator: $translator);
            $legacyCalculator->calculate();

            $this->assertSame(0, $legacyCalculator->totalElevation());

            $explicitCalculator = new LegacyCalculator([0, 2, 0], $method, 1);
            $explicitCalculator->calculate();

            $this->assertSame(2, $explicitCalculator->totalElevation());
            $this->assertFalse(TranslatorRegistry::has());
        });
    }
}
