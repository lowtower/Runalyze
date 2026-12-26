<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Activity\Weather\WeatherCondition;
use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\DatasetContext;
use Twig\Markup;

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

    public function contentFor(DatasetContext $context): string|Markup
    {
        $weather = $context->weather();

        if ($weather->condition() !== WeatherCondition::Unknown && ($context->hasSport() && $context->sport()->isOutside)) {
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

            return new Markup($weather->condition()->icon($context->activity()->isNight(), $TooltipCode), 'UTF-8');
        }

        return '';
    }
}
