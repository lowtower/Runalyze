<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Strategy;

use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherData;
use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Location;

interface StrategyInterface
{
    public function isPossible(): bool;

    public function isCachable(): bool;

    public function loadForecast(Location $location): ?WeatherData;
}
