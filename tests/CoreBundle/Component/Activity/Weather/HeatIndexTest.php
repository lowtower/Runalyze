<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Weather;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Temperature;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\Condition;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\HeatIndex;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\Humidity;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\Pressure;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WindDegree;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WindSpeed;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\TemperatureUnit;
use Runalyze\Profile\Weather\WeatherConditionProfile;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class HeatIndexTest extends TestCase
{
    public function testUnknownHeatIndex(): void
    {
        $obj = new HeatIndex(new FakeTranslator());

        $this->assertTrue($obj->isUnknown());
        $this->assertSame('', $obj->string());
    }

    public function testManualSetting(): void
    {
        $obj = new HeatIndex(new FakeTranslator());
        $obj->set(42);

        $this->assertEquals(42, $obj->value());
    }

    public function testTryingToSetInvalidValue(): void
    {
        $obj = new HeatIndex(new FakeTranslator());

        $this->expectException(InvalidArgumentException::class);

        // @phpstan-ignore argument.type (Intentionally invalid heat index to verify runtime validation.)
        $obj->set('foobar');
    }

    public function testSettingNullMarksAsUnknown(): void
    {
        $obj = new HeatIndex(new FakeTranslator());
        $obj->set(42);
        $obj->set(null);

        $this->assertTrue($obj->isUnknown());
        $this->assertSame('', $obj->string());
    }

    public function testSettingTemperatureInstance(): void
    {
        $temperature = new Temperature(new FakeTranslator(), 20, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::CELSIUS));
        $obj = new HeatIndex(new FakeTranslator());
        $obj->set($temperature);

        $this->assertEqualsWithDelta(20.0, $obj->value(), PHP_FLOAT_EPSILON);
        $this->assertSame(TemperatureUnit::CELSIUS, $obj->unit());
        $this->assertSame($temperature->string(), $obj->string());
    }

    public function testSetFromWeatherWithUnknownTemperature(): void
    {
        $heatIndex = new HeatIndex(new FakeTranslator());
        $heatIndex->setFromWeather(
            $this->weather(null)
        );

        $this->assertTrue($heatIndex->isUnknown());
    }

    public function testSomeValues(): void
    {
        // [temperature, humidity, heatIndex]
        $valuesToTest = [
            [60, 0, 56],
            [60, 100, 60],
            [80, 40, 80],
            [80, 100, 87],
            [88, 65, 98],
            [98, 50, 113],
            [96, 75, 132],
        ];

        $temp = new Temperature(new FakeTranslator(), null, new TemperatureUnit(new FakeTranslator(), TemperatureUnit::FAHRENHEIT));
        $humidity = new Humidity(new FakeTranslator());

        foreach ($valuesToTest as $i => $dataToTest) {
            $temp->setFahrenheit($dataToTest[0]);
            $humidity->set($dataToTest[1]);

            $this->assertEqualsWithDelta(
                $dataToTest[2],
                new HeatIndex(new FakeTranslator(), $temp, $humidity)->value(),
                0.5,
                sprintf('Heat index does not match for $valuesToTest[%u]', $i)
            );
        }
    }

    public function testSettingFromWeather(): void
    {
        $heatIndex = new HeatIndex(new FakeTranslator());
        $heatIndex->setFromWeather(
            $this->weather(12.0)
        );

        $this->assertEqualsWithDelta(10.5, $heatIndex->value(), 0.1);
    }

    private function weather(?float $celsius): Weather
    {
        $translator = new FakeTranslator();

        return new Weather(
            new Temperature($translator, $celsius),
            new Condition(WeatherConditionProfile::UNKNOWN, $translator),
            new WindSpeed($translator),
            new WindDegree($translator),
            new Humidity($translator, 50),
            new Pressure($translator),
            $translator
        );
    }

    public function testWeatherRejectsAnInvalidSource(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->weather(20.0)->setSource(-1);
    }
}
