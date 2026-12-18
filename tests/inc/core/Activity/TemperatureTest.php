<?php

declare(strict_types=1);

namespace Runalyze\Activity;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\TemperatureUnit;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Tests\Fake\LegacyStateFixture;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class TemperatureTest extends \PHPUnit\Framework\TestCase
{
    private int $OriginalDefaultDecimals;

    protected function setUp(): void
    {
        $this->OriginalDefaultDecimals = Temperature::$DefaultDecimals;
    }

    protected function tearDown(): void
    {
        Temperature::$DefaultDecimals = $this->OriginalDefaultDecimals;
    }

    public function testConstructor(): void
    {
        $this->assertEquals('15.0', new Temperature(15, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::CELSIUS), new FakeTranslator())->string(false, 1));
        $this->assertEquals('59.0', new Temperature(15, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::FAHRENHEIT), new FakeTranslator())->string(false, 1));
    }

    public function testConstructorAlwaysInterpretsInputAsCelsiusRegardlessOfPreferredUnit(): void
    {
        $Temperature = new Temperature(15, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::FAHRENHEIT), new FakeTranslator());

        $this->assertEqualsWithDelta(15.0, $Temperature->celsius(), PHP_FLOAT_EPSILON);
    }

    public function testDefaultUnitIsIndependentOfExplicitPreferences(): void
    {
        $translator = new FakeTranslator();

        $this->assertSame(TemperatureUnit::CELSIUS, new Temperature(15, translator: $translator)->unit());
        $this->assertSame(TemperatureUnit::FAHRENHEIT, new Temperature(15, new TemperatureUnit($translator, TemperatureUnit::FAHRENHEIT), $translator)->unit());
        $this->assertSame(TemperatureUnit::CELSIUS, new Temperature(15, translator: $translator)->unit());
    }

    public function testSettingInPreferredUnit(): void
    {
        $this->assertEqualsWithDelta(15, new Temperature(0, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::CELSIUS), new FakeTranslator())->setInPreferredUnit(15)->celsius(), 0.1);
        $this->assertEqualsWithDelta(15.00, new Temperature(0, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::FAHRENHEIT), new FakeTranslator())->setInPreferredUnit(59)->celsius(), 0.1);
    }

    public function testFromCelsius(): void
    {
        $Temperature = new Temperature(null, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::CELSIUS), new FakeTranslator());
        $Temperature->set(15);

        $this->assertEqualsWithDelta(15.00, $Temperature->celsius(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(59.00, $Temperature->fahrenheit(), 0.01);
    }

    public function testFromFahrenheit(): void
    {
        $Temperature = new Temperature(null, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::CELSIUS), new FakeTranslator());
        $Temperature->setFahrenheit(59);

        $this->assertEqualsWithDelta(59.00, $Temperature->fahrenheit(), PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(15, $Temperature->celsius(), 0.01);
    }

    public function testStaticMethod(): void
    {
        $translator = new FakeTranslator();
        new LegacyStateFixture()->run(function (): void {
            $unit = '&nbsp;' . TemperatureUnit::CELSIUS;

            $this->assertSame('10.0' . $unit, Temperature::format(10, true, 1));
            $this->assertSame('12.35' . $unit, Temperature::format(12.3456, true, 2));
        }, $translator);
    }

    public function testEmptyTemperature(): void
    {
        $Temperature = new Temperature(null, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::CELSIUS), new FakeTranslator());

        $this->assertTrue($Temperature->isEmpty());
        $this->assertNull($Temperature->value());
        $this->assertNull($Temperature->celsius());
        $this->assertNull($Temperature->fahrenheit());
    }

    public function testEmptyTemperatureAfterChanging(): void
    {
        $Temperature = new Temperature(13, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::CELSIUS), new FakeTranslator());
        $Temperature->setInPreferredUnit(null);

        $this->assertTrue($Temperature->isEmpty());
        $this->assertNull($Temperature->value());
        $this->assertNull($Temperature->celsius());
        $this->assertNull($Temperature->fahrenheit());
    }

    public function testSetWithEmptyStringResultsInEmptyTemperature(): void
    {
        $Temperature = new Temperature(13, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::CELSIUS), new FakeTranslator());
        $Temperature->set('');

        $this->assertTrue($Temperature->isEmpty());
    }

    public function testSetFahrenheitWithEmptyStringResultsInEmptyTemperature(): void
    {
        $Temperature = new Temperature(13, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::CELSIUS), new FakeTranslator());
        $Temperature->setFahrenheit('');

        $this->assertTrue($Temperature->isEmpty());
    }

    public function testSetParsesCommaAsDecimalSeparator(): void
    {
        $Temperature = new Temperature(null, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::CELSIUS), new FakeTranslator());
        $Temperature->set('15,5');

        $this->assertEqualsWithDelta(15.5, $Temperature->celsius(), PHP_FLOAT_EPSILON);
    }

    public function testSetFahrenheitParsesCommaAsDecimalSeparator(): void
    {
        $Temperature = new Temperature(null, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::CELSIUS), new FakeTranslator());
        $Temperature->setFahrenheit('59,5');

        $this->assertEqualsWithDelta(15.28, $Temperature->celsius(), PHP_FLOAT_EPSILON);
    }

    public function testValueIsAliasForCelsius(): void
    {
        $Temperature = new Temperature(20, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::CELSIUS), new FakeTranslator());

        $this->assertSame($Temperature->celsius(), $Temperature->value());
    }

    public function testUnitReturnsCelsiusSymbolForCelsiusSystem(): void
    {
        $Temperature = new Temperature(20, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::CELSIUS), new FakeTranslator());

        $this->assertSame(TemperatureUnit::CELSIUS, $Temperature->unit());
    }

    public function testUnitReturnsFahrenheitSymbolForFahrenheitSystem(): void
    {
        $Temperature = new Temperature(20, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::FAHRENHEIT), new FakeTranslator());

        $this->assertSame(TemperatureUnit::FAHRENHEIT, $Temperature->unit());
    }

    public function testValueInPreferredUnitReturnsCelsiusForCelsiusSystem(): void
    {
        $Temperature = new Temperature(15, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::CELSIUS), new FakeTranslator());

        $this->assertEqualsWithDelta(15.0, $Temperature->valueInPreferredUnit(), PHP_FLOAT_EPSILON);
    }

    public function testValueInPreferredUnitReturnsFahrenheitForFahrenheitSystem(): void
    {
        $Temperature = new Temperature(15, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::FAHRENHEIT), new FakeTranslator());

        $this->assertEqualsWithDelta(59.0, $Temperature->valueInPreferredUnit(), PHP_FLOAT_EPSILON);
    }

    public function testStringCelsiusReturnsEmptyStringWhenEmpty(): void
    {
        $Temperature = new Temperature(null, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::CELSIUS), new FakeTranslator());

        $this->assertSame('', $Temperature->stringCelsius());
    }

    public function testStringFahrenheitReturnsEmptyStringWhenEmpty(): void
    {
        $Temperature = new Temperature(null, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::CELSIUS), new FakeTranslator());

        $this->assertSame('', $Temperature->stringFahrenheit());
    }

    public function testStringReturnsEmptyStringWhenEmpty(): void
    {
        $Temperature = new Temperature(null, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::FAHRENHEIT), new FakeTranslator());

        $this->assertSame('', $Temperature->string());
    }

    public function testStringCelsiusUsesDefaultDecimalsWhenNotGiven(): void
    {
        Temperature::$DefaultDecimals = 0;

        $Temperature = new Temperature(15.678, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::CELSIUS), new FakeTranslator());

        $this->assertSame('16&nbsp;' . TemperatureUnit::CELSIUS, $Temperature->stringCelsius());
    }

    public function testStringFahrenheitUsesDefaultDecimalsWhenNotGiven(): void
    {
        Temperature::$DefaultDecimals = 0;

        $Temperature = new Temperature(15, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::CELSIUS), new FakeTranslator());

        $this->assertSame('59&nbsp;' . TemperatureUnit::FAHRENHEIT, $Temperature->stringFahrenheit());
    }

    public function testStringDelegatesToStringCelsiusForCelsiusSystem(): void
    {
        $Temperature = new Temperature(15, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::CELSIUS), new FakeTranslator());

        $this->assertSame($Temperature->stringCelsius(), $Temperature->string());
    }

    public function testStringDelegatesToStringFahrenheitForFahrenheitSystem(): void
    {
        $Temperature = new Temperature(15, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::FAHRENHEIT), new FakeTranslator());

        $this->assertSame($Temperature->stringFahrenheit(), $Temperature->string());
    }
}
