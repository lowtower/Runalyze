<?php

declare(strict_types=1);

/**
 * This file contains class::Snowing
 * @package Runalyze\View\Icon\Weather
 */

namespace Runalyze\View\Icon\Weather;

/**
 * Weather icon: Snowing
 * @author Hannes Christiansen
 * @package Runalyze\View\Icon\Weather
 */
class Snowing extends \Runalyze\View\Icon\WeatherIcon
{
    /**
     * Display
     */
    protected function setLayer(): void
    {
        $this->setBaseClass('weather-basecloud');
        $this->setLayerClass('weather-snowy');
    }
}
