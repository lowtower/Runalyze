<?php

declare(strict_types=1);

namespace Runalyze\Tests\Profile\Weather\Mapping;

use Runalyze\Profile\Weather\Mapping\EnglishTextMapping;
use Runalyze\Profile\Weather\WeatherConditionProfile;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class EnglishTextMappingTest extends \PHPUnit\Framework\TestCase
{
    #[\PHPUnit\Framework\Attributes\DataProvider('conditionProvider')]
    public function testMapping(string $text, int $expected): void
    {
        $mapping = new EnglishTextMapping();

        $this->assertSame($expected, $mapping->toInternal($text));
    }

    /**
     * @return \Iterator<string, array{0: string, 1: int}>
     */
    public static function conditionProvider(): \Iterator
    {
        yield 'mostly sunny' => ['mostly sunny', WeatherConditionProfile::SUNNY];
        yield 'sunny' => ['sunny', WeatherConditionProfile::SUNNY];
        yield 'clear' => ['clear', WeatherConditionProfile::SUNNY];
        yield 'partly sunny' => ['partly sunny', WeatherConditionProfile::FAIR];
        yield 'partly cloudy' => ['partly cloudy', WeatherConditionProfile::FAIR];
        yield 'overcast' => ['overcast', WeatherConditionProfile::CLOUDY];
        yield 'mostly cloudy' => ['mostly cloudy', WeatherConditionProfile::CLOUDY];
        yield 'cloudy' => ['cloudy', WeatherConditionProfile::CLOUDY];
        yield 'fog' => ['fog', WeatherConditionProfile::FOGGY];
        yield 'mist' => ['mist', WeatherConditionProfile::CHANGEABLE];
        yield 'chance of rain' => ['chance of rain', WeatherConditionProfile::CHANGEABLE];
        yield 'drizzle' => ['drizzle', WeatherConditionProfile::CHANGEABLE];
        yield 'rain' => ['rain', WeatherConditionProfile::RAINY];
        yield 'light rain' => ['light rain', WeatherConditionProfile::RAINY];
        yield 'rain and snow' => ['rain and snow', WeatherConditionProfile::RAINY];
        yield 'freezing drizzle' => ['freezing drizzle', WeatherConditionProfile::RAINY];
        yield 'sleet' => ['sleet', WeatherConditionProfile::RAINY];
        yield 'scattered showers' => ['scattered showers', WeatherConditionProfile::HEAVYRAIN];
        yield 'showers' => ['showers', WeatherConditionProfile::HEAVYRAIN];
        yield 'storm' => ['storm', WeatherConditionProfile::WINDY];
        yield 'windy' => ['windy', WeatherConditionProfile::WINDY];
        yield 'chance of tstorm' => ['chance of tstorm', WeatherConditionProfile::THUNDERSTORM];
        yield 'scattered thunderstorms' => ['scattered thunderstorms', WeatherConditionProfile::THUNDERSTORM];
        yield 'thunderstorm' => ['thunderstorm', WeatherConditionProfile::THUNDERSTORM];
        yield 'haze' => ['haze', WeatherConditionProfile::SNOWING];
        yield 'flurries' => ['flurries', WeatherConditionProfile::SNOWING];
        yield 'icy' => ['icy', WeatherConditionProfile::SNOWING];
        yield 'snow' => ['snow', WeatherConditionProfile::SNOWING];
        yield 'light snow' => ['light snow', WeatherConditionProfile::SNOWING];
        yield 'chance of snow' => ['chance of snow', WeatherConditionProfile::SNOWING];
        yield 'scattered snow showers' => ['scattered snow showers', WeatherConditionProfile::SNOWING];
        yield 'upper case is normalized' => ['SUNNY', WeatherConditionProfile::SUNNY];
        yield 'unknown text' => ['volcanic ash', WeatherConditionProfile::UNKNOWN];
    }
}
