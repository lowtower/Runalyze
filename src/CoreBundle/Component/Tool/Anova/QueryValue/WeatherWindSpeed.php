<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue;

use Runalyze\Bundle\CoreBundle\Component\Configuration\UnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;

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
