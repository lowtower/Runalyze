<?php

declare(strict_types=1);

namespace App\Component\Tool\Anova\QueryValue;

use App\Component\Configuration\UnitSystem;
use App\Component\Unit\LinearUnit;
use App\Component\Unit\UnitInterface;

class VerticalOscillation extends AbstractOneColumnValue
{
    protected function getColumn(): string
    {
        return 'verticalOscillation';
    }

    public function getValueUnit(UnitSystem $unitSystem): UnitInterface
    {
        return new LinearUnit('cm', 0.1, 1);
    }
}
