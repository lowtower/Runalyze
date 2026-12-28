<?php

declare(strict_types=1);

namespace App\Component\Tool\Anova\QueryValue;

use App\Component\Configuration\UnitSystem;
use App\Component\Unit\LinearUnit;

class FitPerformanceConditionEnd extends AbstractOneColumnValue
{
    protected function getColumn(): string
    {
        return 'fitPerformanceConditionEnd';
    }

    public function getValueUnit(UnitSystem $unitSystem): LinearUnit
    {
        return new LinearUnit(decimals: 0, offset: -100.0);
    }
}
