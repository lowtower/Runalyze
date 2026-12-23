<?php

declare(strict_types=1);

namespace Runalyze\Profile\Weather\Mapping;

use Runalyze\Profile\Mapping\ToInternalMappingInterface;
use Runalyze\Profile\Weather\WeatherConditionProfile;

class OpenMeteoMapping implements ToInternalMappingInterface
{
    /**
     * @see https://open-meteo.com/en/docs#weather_variable_documentation
     *
     * @param int|string $value WMO weather interpretation code
     */
    public function toInternal($value): int
    {
        return match ((int) $value) {
            0 => WeatherConditionProfile::SUNNY,
            1 => WeatherConditionProfile::FAIR,
            2 => WeatherConditionProfile::CHANGEABLE,
            3 => WeatherConditionProfile::CLOUDY,
            45, 48 => WeatherConditionProfile::FOGGY,
            51, 53, 55, 56, 57, 61, 63, 66, 80, 81 => WeatherConditionProfile::RAINY,
            65, 67, 82 => WeatherConditionProfile::HEAVYRAIN,
            71, 73, 75, 77, 85, 86 => WeatherConditionProfile::SNOWING,
            95, 96, 99 => WeatherConditionProfile::THUNDERSTORM,
            default => WeatherConditionProfile::UNKNOWN,
        };
    }
}
