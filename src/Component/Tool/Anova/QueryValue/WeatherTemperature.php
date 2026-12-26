<?php

declare(strict_types=1);

namespace App\Component\Tool\Anova\QueryValue;

use App\Component\Configuration\UnitSystem;
use App\Component\Unit\TemperatureUnit;

class WeatherTemperature extends AbstractOneColumnValue
{
    protected function getColumn(): string
    {
        return 'temperature';
    }

    public function getValueUnit(UnitSystem $unitSystem): TemperatureUnit
    {
        return $unitSystem->getTemperatureUnit();
    }
}
