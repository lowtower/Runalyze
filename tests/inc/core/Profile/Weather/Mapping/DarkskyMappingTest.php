<?php

declare(strict_types=1);

namespace Runalyze\Tests\Profile\Weather\Mapping;

use Runalyze\Profile\Weather\Mapping\DarkskyMapping;
use Runalyze\Profile\Weather\WeatherConditionProfile;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class DarkskyMappingTest extends \PHPUnit\Framework\TestCase
{
    #[\PHPUnit\Framework\Attributes\DataProvider('conditionProvider')]
    public function testMapping(string $icon, int $expected): void
    {
        $mapping = new DarkskyMapping();

        $this->assertSame($expected, $mapping->toInternal($icon));
    }

    /**
     * @return \Iterator<string, array{0: string, 1: int}>
     */
    public static function conditionProvider(): \Iterator
    {
        yield 'clear-day' => ['clear-day', WeatherConditionProfile::FAIR];
        yield 'clear-night' => ['clear-night', WeatherConditionProfile::FAIR];
        yield 'wind' => ['wind', WeatherConditionProfile::WINDY];
        yield 'fog' => ['fog', WeatherConditionProfile::FOGGY];
        yield 'partly-cloudy-night' => ['partly-cloudy-night', WeatherConditionProfile::CHANGEABLE];
        yield 'partly-cloudy-day' => ['partly-cloudy-day', WeatherConditionProfile::CHANGEABLE];
        yield 'cloudy' => ['cloudy', WeatherConditionProfile::CLOUDY];
        yield 'rain' => ['rain', WeatherConditionProfile::RAINY];
        yield 'snow' => ['snow', WeatherConditionProfile::SNOWING];
        yield 'sleet' => ['sleet', WeatherConditionProfile::SNOWING];
        yield 'unknown icon' => ['hail', WeatherConditionProfile::UNKNOWN];
    }
}
