<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue;

use Runalyze\Bundle\CoreBundle\Component\Configuration\UnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Unit\TemperatureUnit;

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
