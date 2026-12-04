<?php

declare(strict_types=1);

use Runalyze\Activity\Temperature;
use Runalyze\Data\Weather\HeatIndex;
use Runalyze\Data\Weather\Humidity;
use Runalyze\Parameter\Application\TemperatureUnit;

final class HeatIndexTest extends \PHPUnit\Framework\TestCase
{
    public function testUnknownHeatIndex(): void
    {
        $obj = new HeatIndex();

        $this->assertTrue($obj->isUnknown());
        $this->assertSame('', $obj->string());
    }

    public function testManualSetting(): void
    {
        $obj = new HeatIndex();
        $obj->set(42);

        $this->assertEquals(42, $obj->value());
    }

    public function testTryingToSetInvalidValue(): void
    {
        $obj = new HeatIndex();

        $this->expectException(\InvalidArgumentException::class);

        // @phpstan-ignore argument.type (Intentionally invalid heat index to verify runtime validation.)
        $obj->set('foobar');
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

        $temp = new Temperature(null, new TemperatureUnit(TemperatureUnit::FAHRENHEIT));
        $humidity = new Humidity();

        foreach ($valuesToTest as $i => $dataToTest) {
            $temp->setFahrenheit($dataToTest[0]);
            $humidity->set($dataToTest[1]);

            $this->assertEqualsWithDelta(
                $dataToTest[2],
                new HeatIndex($temp, $humidity)->value(),
                0.5,
                sprintf('Heat index does not match for $valuesToTest[%u]', $i)
            );
        }
    }

    public function testSettingFromWeather(): void
    {
        $heatIndex = new HeatIndex();
        $heatIndex->setFromWeather(
            new \Runalyze\Data\Weather(
                new \Runalyze\Activity\Temperature(12.0),
                new \Runalyze\Data\Weather\Condition(\Runalyze\Profile\Weather\WeatherConditionProfile::UNKNOWN),
                new \Runalyze\Data\Weather\WindSpeed(),
                new \Runalyze\Data\Weather\WindDegree(),
                new \Runalyze\Data\Weather\Humidity(50),
                new \Runalyze\Data\Weather\Pressure()
            )
        );

        $this->assertEqualsWithDelta(10.5, $heatIndex->value(), 0.1);
    }
}
