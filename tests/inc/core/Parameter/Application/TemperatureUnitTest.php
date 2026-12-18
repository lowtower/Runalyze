<?php

declare(strict_types=1);

namespace Runalyze\Parameter\Application;

use Runalyze\Tests\Fake\FakeTranslator;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class TemperatureUnitTest extends \PHPUnit\Framework\TestCase
{
    protected TemperatureUnit $object;

    protected function setUp(): void
    {
        $this->object = new TemperatureUnit(translator: new FakeTranslator());
    }

    public function testHasTemperature(): void
    {
        $this->object->set(TemperatureUnit::CELSIUS);
        $this->assertTrue($this->object->isCelsius());
        $this->assertFalse($this->object->isFahrenheit());

        $this->object->set(TemperatureUnit::FAHRENHEIT);
        $this->assertFalse($this->object->isCelsius());
        $this->assertTrue($this->object->isFahrenheit());
    }

    public function testCelsiusToUnit(): void
    {
        $this->object->set(TemperatureUnit::CELSIUS);
        $this->assertEqualsWithDelta(20.0, $this->object->celsiusToUnit(20.0), 0.001);

        $this->object->set(TemperatureUnit::FAHRENHEIT);
        $this->assertEqualsWithDelta(68.0, $this->object->celsiusToUnit(20.0), 0.001);
    }

    public function testOptions(): void
    {
        $unit = new TemperatureUnit(TemperatureUnit::CELSIUS, new FakeTranslator());

        $this->assertSame([
            TemperatureUnit::CELSIUS => 'Celsius (°C)',
            TemperatureUnit::FAHRENHEIT => 'Fahrenheit (°F)',
        ], $unit->options());
    }
}
