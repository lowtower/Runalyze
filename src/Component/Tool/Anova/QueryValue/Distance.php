<?php

declare(strict_types=1);

namespace App\Component\Tool\Anova\QueryValue;

use App\Component\Configuration\UnitSystem;
use App\Component\Unit\DistanceUnit;

class Distance extends AbstractOneColumnValue
{
    protected function getColumn(): string
    {
        return 'distance';
    }

    public function getValueUnit(UnitSystem $unitSystem): DistanceUnit
    {
        return $unitSystem->getDistanceUnit();
    }
}
