<?php

/**
 * This file contains class::Weather
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

/**
 * Dataset key: Weather
 *
 * @author Hannes Christiansen
 * @package Runalyze\Dataset\Keys
 */
class Weather extends AbstractKey
{
    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::WEATHER;
    }

    /**
     * Database key
     */
    public function column(): array
    {
        return ['weatherid', 'is_night', 'temperature', 'wind_speed', 'wind_deg', 'humidity', 'pressure'];
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('Weather');
    }

    /**
     * @codeCoverageIgnore
     */
    public function shortLabel(): string
    {
        return '';
    }

    /**
     * Get string to display this dataset value
     */
    public function stringFor(DatasetContext $context): string
    {
        if (! $context->activity()->weather()->condition()->isUnknown() && ($context->hasSport() && $context->sport()->isOutside())) {
            $icon = $context->activity()
                ->weather()
                ->condition()
                ->icon();
            $weather = $context->activity()
                ->weather();

            if ($context->activity()->isNight()) {
                $icon->setAsNight();
            }

            $TooltipCode = '';

            if ($context->hasData('temperature')) {
                $TooltipCode .= $this->translator->trans('Temperature') . ': ' . $weather->temperature()->string() . '<br>';
            }

            if ($context->hasData('humidity')) {
                $TooltipCode .= $this->translator->trans('Humidity') . ': ' . $weather->humidity()->string() . '<br>';
            }

            if ($context->hasData('pressure')) {
                $TooltipCode .= $this->translator->trans('Pressure') . ': ' . $weather->pressure()->string() . '<br>';
            }

            if ($context->hasData('wind_speed')) {
                $TooltipCode .= $this->translator->trans('Wind Speed') . ': ' . $weather->windSpeed()->string() . '<br>';
            }

            if ($context->hasData('wind_deg')) {
                $TooltipCode .= $this->translator->trans('Wind Degree') . ': ' . $weather->windDegree()->string() . '<br>';
            }

            $icon->setTooltip($TooltipCode);
            return $icon->code();
        }

        return '';
    }
}
