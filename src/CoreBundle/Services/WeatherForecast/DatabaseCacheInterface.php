<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\WeatherForecast;

use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherData;

interface DatabaseCacheInterface
{
    /**
     * @param int $timeTolerance [s]
     */
    public function getCachedWeatherDataFor(Location $location, int $timeTolerance): ?WeatherData;

    public function cacheWeatherData(WeatherData $data, Location $location): void;
}
