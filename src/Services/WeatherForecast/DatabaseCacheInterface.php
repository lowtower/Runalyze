<?php

declare(strict_types=1);

namespace App\Services\WeatherForecast;

use App\Component\Activity\Weather\WeatherData;

interface DatabaseCacheInterface
{
    /**
     * @param int $timeTolerance [s]
     */
    public function getCachedWeatherDataFor(Location $location, int $timeTolerance): ?WeatherData;

    public function cacheWeatherData(WeatherData $data, Location $location): void;
}
