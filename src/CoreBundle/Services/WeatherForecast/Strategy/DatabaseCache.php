<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Strategy;

use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherData;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\DatabaseCacheInterface;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Location;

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
