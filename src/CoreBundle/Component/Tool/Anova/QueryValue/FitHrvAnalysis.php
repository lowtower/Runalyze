<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue;

use Runalyze\Bundle\CoreBundle\Component\Configuration\UnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Unit\LinearUnit;

class FitHrvAnalysis extends AbstractOneColumnValue
{
    protected function getColumn(): string
    {
        return 'fitHrvAnalysis';
    }

    public function getValueUnit(UnitSystem $unitSystem): LinearUnit
    {
        return new LinearUnit();
    }
}
