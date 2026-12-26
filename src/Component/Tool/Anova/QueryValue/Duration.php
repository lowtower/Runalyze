<?php

declare(strict_types=1);

namespace App\Component\Tool\Anova\QueryValue;

use App\Component\Configuration\UnitSystem;
use App\Component\Unit\LinearUnit;

class Duration extends AbstractOneColumnValue
{
    protected function getColumn(): string
    {
        return 's';
    }

    public function getValueUnit(UnitSystem $unitSystem): LinearUnit
    {
        return new LinearUnit('h', 1 / 3600, 1);
    }
}
