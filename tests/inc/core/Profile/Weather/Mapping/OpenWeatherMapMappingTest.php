<?php

declare(strict_types=1);

namespace Runalyze\Tests\Profile\Weather\Mapping;

use Runalyze\Profile\Weather\Mapping\OpenWeatherMapMapping;
use Runalyze\Profile\Weather\WeatherConditionProfile;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class OpenWeatherMapMappingTest extends \PHPUnit\Framework\TestCase
{
    #[\PHPUnit\Framework\Attributes\DataProvider('conditionProvider')]
    public function testMapping(int $openWeatherMapCode, int $expected): void
    {
        $mapping = new OpenWeatherMapMapping();

        $this->assertSame($expected, $mapping->toInternal($openWeatherMapCode));
    }

    /**
     * @return \Iterator<int, array<int>>
     */
    public static function conditionProvider(): \Iterator
    {
        yield [800, WeatherConditionProfile::SUNNY];
        yield [801, WeatherConditionProfile::FAIR];
        yield [200, WeatherConditionProfile::THUNDERSTORM];
        yield [210, WeatherConditionProfile::THUNDERSTORM];
        yield [211, WeatherConditionProfile::THUNDERSTORM];
        yield [212, WeatherConditionProfile::THUNDERSTORM];
        yield [221, WeatherConditionProfile::THUNDERSTORM];
        yield [230, WeatherConditionProfile::THUNDERSTORM];
        yield [231, WeatherConditionProfile::THUNDERSTORM];
        yield [232, WeatherConditionProfile::THUNDERSTORM];
        yield [300, WeatherConditionProfile::CHANGEABLE];
        yield [301, WeatherConditionProfile::CHANGEABLE];
        yield [802, WeatherConditionProfile::CHANGEABLE];
        yield [701, WeatherConditionProfile::CHANGEABLE];
        yield [711, WeatherConditionProfile::CHANGEABLE];
        yield [721, WeatherConditionProfile::CHANGEABLE];
        yield [731, WeatherConditionProfile::CHANGEABLE];
        yield [741, WeatherConditionProfile::CHANGEABLE];
        yield [803, WeatherConditionProfile::CLOUDY];
        yield [804, WeatherConditionProfile::CLOUDY];
        yield [502, WeatherConditionProfile::HEAVYRAIN];
        yield [503, WeatherConditionProfile::HEAVYRAIN];
        yield [504, WeatherConditionProfile::HEAVYRAIN];
        yield [521, WeatherConditionProfile::HEAVYRAIN];
        yield [522, WeatherConditionProfile::HEAVYRAIN];
        yield [531, WeatherConditionProfile::HEAVYRAIN];
        yield [500, WeatherConditionProfile::RAINY];
        yield [501, WeatherConditionProfile::RAINY];
        yield [511, WeatherConditionProfile::RAINY];
        yield [520, WeatherConditionProfile::RAINY];
        yield [302, WeatherConditionProfile::RAINY];
        yield [310, WeatherConditionProfile::RAINY];
        yield [311, WeatherConditionProfile::RAINY];
        yield [312, WeatherConditionProfile::RAINY];
        yield [321, WeatherConditionProfile::RAINY];
        yield [201, WeatherConditionProfile::RAINY];
        yield [202, WeatherConditionProfile::RAINY];
        yield [600, WeatherConditionProfile::SNOWING];
        yield [601, WeatherConditionProfile::SNOWING];
        yield [602, WeatherConditionProfile::SNOWING];
        yield [611, WeatherConditionProfile::SNOWING];
        yield [621, WeatherConditionProfile::SNOWING];
        yield [999, WeatherConditionProfile::UNKNOWN];
    }
}
