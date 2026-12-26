<?php

declare(strict_types=1);

namespace App\Component\Tool\Anova\QueryValue;

use App\Component\Configuration\UnitSystem;
use App\Component\Unit\PaceUnit;

class WeatherWindSpeed extends AbstractOneColumnValue
{
    protected function getColumn(): string
    {
        return 'windSpeed';
    }

    public function getValueUnit(UnitSystem $unitSystem): PaceUnit
    {
        return $unitSystem->getWindSpeedUnit();
    }
}
