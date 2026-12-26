<?php

declare(strict_types=1);

namespace App\Services\WeatherForecast\Strategy;

use App\Component\Activity\Weather\WeatherData;
use App\Services\WeatherForecast\Location;

interface StrategyInterface
{
    public function isPossible(): bool;

    public function isCachable(): bool;

    public function loadForecast(Location $location): ?WeatherData;
}
