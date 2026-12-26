<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherCondition;
use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

final class Weather extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['weatherid', 'is_night', 'temperature', 'wind_speed', 'wind_deg', 'humidity', 'pressure'];
    }

    public function label(): string
    {
        return $this->translator->trans('Weather');
    }

    public function shortLabel(): string
    {
        return '';
    }

    public function stringFor(DatasetContext $context): string
    {
        $weather = $context->weather();

        if ($weather->condition() !== WeatherCondition::Unknown && ($context->hasSport() && $context->sport()->isOutside())) {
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

            return $weather->condition()
                ->icon($context->activity()->isNight(), $TooltipCode);
        }

        return '';
    }
}
