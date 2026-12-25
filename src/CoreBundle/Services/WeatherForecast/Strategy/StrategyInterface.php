<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Strategy;

use Runalyze\Bundle\CoreBundle\Services\WeatherForecast\Location;
use Runalyze\Parser\Activity\Common\Data\WeatherData;

interface StrategyInterface
{
    public function isPossible(): bool;

    public function isCachable(): bool;

    public function loadForecast(Location $location): ?WeatherData;
}
