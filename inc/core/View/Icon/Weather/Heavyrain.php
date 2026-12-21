<?php

declare(strict_types=1);

/**
 * This file contains class::Heavyrain
 * @package Runalyze\View\Icon\Weather
 */

namespace Runalyze\View\Icon\Weather;

/**
 * Weather icon: Heavyrain
 * @author Hannes Christiansen
 * @package Runalyze\View\Icon\Weather
 */
class Heavyrain extends \Runalyze\View\Icon\WeatherIcon
{
    /**
     * Display
     */
    protected function setLayer(): void
    {
        $this->setBaseClass('weather-basecloud');
        $this->setLayerClass('weather-showers');
    }
}
