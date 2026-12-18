<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration\Parameter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\TemperatureUnit;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class TemperatureUnitTest extends TestCase
{
    protected TemperatureUnit $object;

    protected function setUp(): void
    {
        $this->object = new TemperatureUnit(new FakeTranslator());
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
        $unit = new TemperatureUnit(new FakeTranslator(), TemperatureUnit::CELSIUS);

        $this->assertSame([
            TemperatureUnit::CELSIUS => 'Celsius (°C)',
            TemperatureUnit::FAHRENHEIT => 'Fahrenheit (°F)',
        ], $unit->options());
    }

    public function testOptionsUseInjectedTranslator(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

        $parameter = new TemperatureUnit($translator);

        $this->assertSame([
            TemperatureUnit::CELSIUS => 'translated: Celsius (°C)',
            TemperatureUnit::FAHRENHEIT => 'translated: Fahrenheit (°F)',
        ], $parameter->options());
    }
}
