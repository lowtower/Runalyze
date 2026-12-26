<?php

declare(strict_types=1);

namespace App\Component\Tool\Anova\QueryValue;

use App\Component\Configuration\UnitSystem;
use App\Component\Unit\LinearUnit;

class Power extends AbstractOneColumnValue
{
    protected function getColumn(): string
    {
        return 'power';
    }

    public function getValueUnit(UnitSystem $unitSystem): LinearUnit
    {
        return new LinearUnit('W');
    }
}
