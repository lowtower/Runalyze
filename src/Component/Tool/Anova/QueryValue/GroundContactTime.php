<?php

declare(strict_types=1);

namespace App\Component\Tool\Anova\QueryValue;

use App\Component\Configuration\UnitSystem;
use App\Component\Unit\LinearUnit;

class GroundContactTime extends AbstractOneColumnValue
{
    protected function getColumn(): string
    {
        return 'groundcontact';
    }

    public function getValueUnit(UnitSystem $unitSystem): LinearUnit
    {
        return new LinearUnit('ms');
    }
}
