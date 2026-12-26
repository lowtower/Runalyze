<?php

declare(strict_types=1);

namespace App\Component\Tool\Anova\QueryValue;

use App\Component\Configuration\UnitSystem;
use App\Component\Unit\LinearUnit;

class GroundContactBalance extends AbstractOneColumnValue
{
    protected function getColumn(): string
    {
        return 'groundcontactBalance';
    }

    public function getValueUnit(UnitSystem $unitSystem): LinearUnit
    {
        return new LinearUnit('%L', 0.01, 2);
    }
}
