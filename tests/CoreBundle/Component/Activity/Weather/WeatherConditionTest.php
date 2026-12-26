<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Weather;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherCondition;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class WeatherConditionTest extends TestCase
{
    public function testStoredId(): void
    {
        $this->assertSame(WeatherCondition::Rainy, WeatherCondition::fromId(6));
        $this->assertSame(WeatherCondition::Unknown, WeatherCondition::fromId(0));
        $this->assertSame(WeatherCondition::Unknown, WeatherCondition::fromId(99));
        $this->assertSame(WeatherCondition::Unknown, WeatherCondition::fromId(null));
    }

    #[DataProvider('conditions')]
    public function testNameAndIcons(WeatherCondition $condition, string $name, string $day, string $night): void
    {
        $this->assertSame($name, $condition->trans(new FakeTranslator()));
        $this->assertSame($day, $condition->icon());
        $this->assertSame($night, $condition->icon(true));
    }

    /**
     * @return iterable<string, array{WeatherCondition, string, string, string}>
     */
    public static function conditions(): iterable
    {
        yield 'unknown' => [WeatherCondition::Unknown, 'unknown', '<i class="weather"></i>', '<i class="weather"></i>'];
        yield 'sunny' => [WeatherCondition::Sunny, 'sunny', '<i class="weather weather-sun"></i>', '<i class="weather weather-moon"></i>'];
        yield 'fair' => [WeatherCondition::Fair, 'fair', '<i class="weather"><i class="weather-cloudy weather-sunny"></i></i>', '<i class="weather"><i class="weather-cloudy weather-sunny weather-night"></i></i>'];
        yield 'cloudy' => [WeatherCondition::Cloudy, 'cloudy', '<i class="weather weather-cloudy"></i>', '<i class="weather weather-cloudy"><i class="weather-night"></i></i>'];
        yield 'changeable' => [WeatherCondition::Changeable, 'changeable', '<i class="weather weather-basecloud"><i class="weather-drizzle weather-sunny"></i></i>', '<i class="weather weather-basecloud"><i class="weather-drizzle weather-night"></i></i>'];
        yield 'rainy' => [WeatherCondition::Rainy, 'rainy', '<i class="weather weather-basecloud"><i class="weather-drizzle"></i></i>', '<i class="weather weather-basecloud"><i class="weather-drizzle weather-night"></i></i>'];
        yield 'snowing' => [WeatherCondition::Snowing, 'snowing', '<i class="weather weather-basecloud"><i class="weather-snowy"></i></i>', '<i class="weather weather-basecloud"><i class="weather-snowy weather-night"></i></i>'];
        yield 'heavy rain' => [WeatherCondition::HeavyRain, 'heavy rain', '<i class="weather weather-basecloud"><i class="weather-showers"></i></i>', '<i class="weather weather-basecloud"><i class="weather-showers weather-night"></i></i>'];
        yield 'foggy' => [WeatherCondition::Foggy, 'foggy', '<i class="weather"><i class="weather-mist"></i></i>', '<i class="weather"><i class="weather-mist"></i></i>'];
        yield 'thunderstorm' => [WeatherCondition::Thunderstorm, 'thundery', '<i class="weather weather-basethundercloud"><i class="weather-thunder"></i></i>', '<i class="weather weather-basethundercloud"><i class="weather-thunder weather-night"></i></i>'];
        yield 'windy' => [WeatherCondition::Windy, 'windy', '<i class="weather"><i class="weather-windy"></i></i>', '<i class="weather"><i class="weather-windy"></i></i>'];
    }

    public function testIconWithTooltip(): void
    {
        $this->assertSame('<i class="weather weather-sun" rel="tooltip" title="20 °C"></i>', WeatherCondition::Sunny->icon(tooltip: '20 °C'));
    }

    /**
     * @param non-empty-list<int|null> $codes
     */
    #[DataProvider('openWeatherMapConditions')]
    public function testConditionOfOpenWeatherMap(WeatherCondition $expected, array $codes): void
    {
        foreach ($codes as $value) {
            $this->assertSame($expected, WeatherCondition::fromOpenWeatherMap($value), (string) $value);
        }
    }

    /**
     * @return iterable<string, array{WeatherCondition, non-empty-list<int|null>}>
     */
    public static function openWeatherMapConditions(): iterable
    {
        yield 'sunny' => [WeatherCondition::Sunny, [800]];
        yield 'fair' => [WeatherCondition::Fair, [801]];
        yield 'thunderstorm' => [WeatherCondition::Thunderstorm, [200, 210, 211, 212, 221, 230, 231, 232]];
        yield 'changeable' => [WeatherCondition::Changeable, [300, 301, 802, 701, 711, 721, 731, 741]];
        yield 'cloudy' => [WeatherCondition::Cloudy, [803, 804]];
        yield 'heavy rain' => [WeatherCondition::HeavyRain, [502, 503, 504, 521, 522, 531]];
        yield 'rainy' => [WeatherCondition::Rainy, [500, 501, 511, 520, 302, 310, 311, 312, 321, 201, 202]];
        yield 'snowing' => [WeatherCondition::Snowing, [600, 601, 602, 611, 621]];
        yield 'unknown' => [WeatherCondition::Unknown, [999, null]];
    }

    /**
     * @param non-empty-list<int|null> $codes
     */
    #[DataProvider('meteostatConditions')]
    public function testConditionOfMeteostat(WeatherCondition $expected, array $codes): void
    {
        foreach ($codes as $value) {
            $this->assertSame($expected, WeatherCondition::fromMeteostat($value), (string) $value);
        }
    }

    /**
     * @return iterable<string, array{WeatherCondition, non-empty-list<int|null>}>
     */
    public static function meteostatConditions(): iterable
    {
        yield 'sunny' => [WeatherCondition::Sunny, [1]];
        yield 'fair' => [WeatherCondition::Fair, [2]];
        yield 'cloudy' => [WeatherCondition::Cloudy, [3]];
        yield 'changeable' => [WeatherCondition::Changeable, [4]];
        yield 'foggy' => [WeatherCondition::Foggy, [5]];
        yield 'heavy rain' => [WeatherCondition::HeavyRain, [11]];
        yield 'snowing' => [WeatherCondition::Snowing, [20]];
        yield 'thunderstorm' => [WeatherCondition::Thunderstorm, [25]];
        yield 'windy' => [WeatherCondition::Windy, [27]];
        yield 'unknown' => [WeatherCondition::Unknown, [999, null]];
    }

    /**
     * @param non-empty-list<int|null> $codes
     */
    #[DataProvider('openMeteoConditions')]
    public function testConditionOfOpenMeteo(WeatherCondition $expected, array $codes): void
    {
        foreach ($codes as $value) {
            $this->assertSame($expected, WeatherCondition::fromOpenMeteo($value), (string) $value);
        }
    }

    /**
     * @return iterable<string, array{WeatherCondition, non-empty-list<int|null>}>
     */
    public static function openMeteoConditions(): iterable
    {
        yield 'sunny' => [WeatherCondition::Sunny, [0]];
        yield 'fair' => [WeatherCondition::Fair, [1]];
        yield 'changeable' => [WeatherCondition::Changeable, [2]];
        yield 'cloudy' => [WeatherCondition::Cloudy, [3]];
        yield 'foggy' => [WeatherCondition::Foggy, [45]];
        yield 'rainy' => [WeatherCondition::Rainy, [63]];
        yield 'heavy rain' => [WeatherCondition::HeavyRain, [65, 82]];
        yield 'snowing' => [WeatherCondition::Snowing, [71]];
        yield 'thunderstorm' => [WeatherCondition::Thunderstorm, [95]];
        yield 'unknown' => [WeatherCondition::Unknown, [42, null]];
    }

    /**
     * @param non-empty-list<string> $texts
     */
    #[DataProvider('englishTextConditions')]
    public function testConditionOfEnglishText(WeatherCondition $expected, array $texts): void
    {
        foreach ($texts as $value) {
            $this->assertSame($expected, WeatherCondition::fromEnglishText($value), (string) $value);
        }
    }

    /**
     * @return iterable<string, array{WeatherCondition, non-empty-list<string>}>
     */
    public static function englishTextConditions(): iterable
    {
        yield 'sunny' => [WeatherCondition::Sunny, ['mostly sunny', 'sunny', 'clear', 'SUNNY']];
        yield 'fair' => [WeatherCondition::Fair, ['partly sunny', 'partly cloudy']];
        yield 'cloudy' => [WeatherCondition::Cloudy, ['overcast', 'mostly cloudy', 'cloudy']];
        yield 'foggy' => [WeatherCondition::Foggy, ['fog']];
        yield 'changeable' => [WeatherCondition::Changeable, ['mist', 'chance of rain', 'drizzle']];
        yield 'rainy' => [WeatherCondition::Rainy, ['rain', 'light rain', 'rain and snow', 'freezing drizzle', 'sleet']];
        yield 'heavy rain' => [WeatherCondition::HeavyRain, ['scattered showers', 'showers']];
        yield 'windy' => [WeatherCondition::Windy, ['storm', 'windy']];
        yield 'thunderstorm' => [WeatherCondition::Thunderstorm, ['chance of tstorm', 'scattered thunderstorms', 'thunderstorm']];
        yield 'snowing' => [WeatherCondition::Snowing, ['haze', 'flurries', 'icy', 'snow', 'light snow', 'chance of snow', 'scattered snow showers']];
        yield 'unknown' => [WeatherCondition::Unknown, ['volcanic ash']];
    }
}
