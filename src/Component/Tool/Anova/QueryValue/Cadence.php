<?php

declare(strict_types=1);

namespace App\Component\Tool\Anova\QueryValue;

use App\Component\Configuration\UnitSystem;
use App\Component\Unit\LinearUnit;

class Cadence extends AbstractOneColumnValue
{
    protected function getColumn(): string
    {
        return 'cadence';
    }

    public function getValueUnit(UnitSystem $unitSystem): LinearUnit
    {
        return $unitSystem->getCadenceUnit();
    }
}
