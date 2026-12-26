<?php

declare(strict_types=1);

namespace App\Component\Tool\Anova\QueryValue;

use App\Component\Configuration\UnitSystem;
use App\Component\Unit\LinearUnit;

class PercentageHilly extends AbstractOneColumnValue
{
    protected function getColumn(): string
    {
        return 'percentageHilly';
    }

    public function getValueUnit(UnitSystem $unitSystem): LinearUnit
    {
        return new LinearUnit('%', 100, 0);
    }
}
