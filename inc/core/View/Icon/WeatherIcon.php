<?php

declare(strict_types=1);

/**
 * This file contains class::WeatherIcon
 * @package Runalyze\View\Icon
 */

namespace Runalyze\View\Icon;

/**
 * Weather icon
 *
 * @see http://forecastfont.iconvau.lt/
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Icon
 */
abstract class WeatherIcon extends \Runalyze\View\Icon
{
    /**
     * Base layer: cloud
     * @var string
     */
    public const BASE_CLOUD = 'weather-basecloud';

    /**
     * Base layer
     * @var string
     */
    protected $Base = '';

    /**
     * Layer
     * @var string
     */
    protected $Layer = '';

    /**
     * Weather Icon
     * @param bool $isNight
     */
    public function __construct($isNight = false)
    {
        parent::__construct('');

        $this->setLayer();

        if ($isNight) {
            $this->setAsNight();
        }
    }

    abstract protected function setLayer(): void;

    /**
     * Set base layer
     * @param string $layer
     */
    protected function setBaseClass($layer): void
    {
        $this->Base = $layer;
    }

    /**
     * Add layer
     * @param string $layer
     */
    protected function setLayerClass($layer): void
    {
        $this->Layer = $layer;
    }

    /**
     * Set weather icon as night
     */
    public function setAsNight(): void
    {
        $this->Layer .= ' weather-night';
    }

    /**
     * Display
     */
    public function code(): string
    {
        $code = '<i class="weather ' . $this->Base . '"' . $this->tooltipAttributes() . '>';

        if (! empty($this->Layer)) {
            $code .= '<i class="' . $this->Layer . '"></i>';
        }

        return $code . '</i>';
    }
}
