<?php

declare(strict_types=1);

namespace App\Component\Tool\Anova\QueryValue;

use App\Component\Configuration\UnitSystem;
use App\Component\Unit\HeartRateUnit;

class HeartRateMaximum extends AbstractOneColumnValue
{
    protected function getColumn(): string
    {
        return 'pulseMax';
    }

    public function getValueUnit(UnitSystem $unitSystem): HeartRateUnit
    {
        return $unitSystem->getHeartRateUnit();
    }
}
