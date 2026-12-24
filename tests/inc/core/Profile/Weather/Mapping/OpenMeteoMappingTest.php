<?php

declare(strict_types=1);

namespace Runalyze\Tests\Profile\Weather\Mapping;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Runalyze\Profile\Weather\Mapping\OpenMeteoMapping;
use Runalyze\Profile\Weather\WeatherConditionProfile;

final class OpenMeteoMappingTest extends TestCase
{
    /**
     * @return iterable<string, array{int, int}>
     */
    public static function provideWeatherCodes(): iterable
    {
        yield 'clear sky' => [0, WeatherConditionProfile::SUNNY];
        yield 'mainly clear' => [1, WeatherConditionProfile::FAIR];
        yield 'partly cloudy' => [2, WeatherConditionProfile::CHANGEABLE];
        yield 'overcast' => [3, WeatherConditionProfile::CLOUDY];
        yield 'fog' => [45, WeatherConditionProfile::FOGGY];
        yield 'moderate rain' => [63, WeatherConditionProfile::RAINY];
        yield 'heavy rain' => [65, WeatherConditionProfile::HEAVYRAIN];
        yield 'violent rain showers' => [82, WeatherConditionProfile::HEAVYRAIN];
        yield 'slight snow fall' => [71, WeatherConditionProfile::SNOWING];
        yield 'thunderstorm' => [95, WeatherConditionProfile::THUNDERSTORM];
        yield 'undefined code' => [42, WeatherConditionProfile::UNKNOWN];
    }

    #[DataProvider('provideWeatherCodes')]
    public function testMapping(int $weatherCode, int $expected): void
    {
        $this->assertSame($expected, new OpenMeteoMapping()->toInternal($weatherCode));
    }
}
