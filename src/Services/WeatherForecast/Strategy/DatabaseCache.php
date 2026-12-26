<?php

declare(strict_types=1);

namespace App\Services\WeatherForecast\Strategy;

use App\Component\Activity\Weather\WeatherData;
use App\Services\WeatherForecast\DatabaseCacheInterface;
use App\Services\WeatherForecast\Location;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('runalyze.weather_strategy', [
    'priority' => 200,
])]
class DatabaseCache implements StrategyInterface
{
    /**
     * @var int [s]
     */
    public const int TIME_PRECISION = 1800;

    public function __construct(
        private readonly DatabaseCacheInterface $cache
    ) {}

    public function isPossible(): bool
    {
        return true;
    }

    public function isCachable(): bool
    {
        return false;
    }

    public function loadForecast(Location $location): ?WeatherData
    {
        return $this->cache->getCachedWeatherDataFor($location, self::TIME_PRECISION);
    }
}
