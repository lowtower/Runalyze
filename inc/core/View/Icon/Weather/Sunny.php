<?php

declare(strict_types=1);

/**
 * This file contains class::Sunny
 * @package Runalyze\View\Icon\Weather
 */

namespace Runalyze\View\Icon\Weather;

/**
 * Weather icon: Sunny
 * @author Hannes Christiansen
 * @package Runalyze\View\Icon\Weather
 */
class Sunny extends \Runalyze\View\Icon\WeatherIcon
{
    /**
     * Display
     */
    protected function setLayer(): void
    {
        $this->setBaseClass('weather-sun');
    }

    /**
     * Set weather icon as night
     */
    public function setAsNight(): void
    {
        $this->setBaseClass('weather-moon');
    }
}
