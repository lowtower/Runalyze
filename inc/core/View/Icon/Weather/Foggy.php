<?php

declare(strict_types=1);

/**
 * This file contains class::Foggy
 * @package Runalyze\View\Icon\Weather
 */

namespace Runalyze\View\Icon\Weather;

/**
 * Weather icon: Foggy
 * @author Hannes Christiansen
 * @package Runalyze\View\Icon\Weather
 */
class Foggy extends \Runalyze\View\Icon\WeatherIcon
{
    /**
     * Display
     */
    protected function setLayer(): void
    {
        $this->setLayerClass('weather-mist');
    }

    /**
     * Set weather icon as night
     */
    public function setAsNight(): void
    {
        // Not possible
    }
}
