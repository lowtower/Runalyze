<?php

declare(strict_types=1);

/**
 * This file contains class::Cloudy
 * @package Runalyze\View\Icon\Weather
 */

namespace Runalyze\View\Icon\Weather;

/**
 * Weather icon: Cloudy
 * @author Hannes Christiansen
 * @package Runalyze\View\Icon\Weather
 */
class Cloudy extends \Runalyze\View\Icon\WeatherIcon
{
    /**
     * Display
     */
    protected function setLayer(): void
    {
        $this->setBaseClass('weather-cloudy');
    }
}
