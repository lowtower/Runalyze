<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue;

use Runalyze\Bundle\CoreBundle\Component\Configuration\UnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Unit\LinearUnit;

class FitPerformanceConditionStart extends AbstractOneColumnValue
{
    protected function getColumn(): string
    {
        return 'fitPerformanceCondition';
    }

    public function getValueUnit(UnitSystem $unitSystem): LinearUnit
    {
        return new LinearUnit(decimals: 0, offset: -100.0);
    }
}
