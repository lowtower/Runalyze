<?php

declare(strict_types=1);

namespace App\Component\Tool\Anova\QueryValue;

use App\Component\Configuration\UnitSystem;
use App\Component\Unit\LinearUnit;

class FitRecoveryTime extends AbstractOneColumnValue
{
    protected function getColumn(): string
    {
        return 'fitRecoveryTime';
    }

    public function getValueUnit(UnitSystem $unitSystem): LinearUnit
    {
        return new LinearUnit('h', 1 / 60, 0);
    }
}
