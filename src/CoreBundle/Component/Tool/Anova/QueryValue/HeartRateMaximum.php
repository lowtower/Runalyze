<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue;

use Runalyze\Bundle\CoreBundle\Component\Configuration\UnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Unit\HeartRateUnit;

class HeartRateMaximum extends AbstractOneColumnValue
{
    protected function getColumn(): string
    {
        return 'pulseMax';
    }

    public function getValueUnit(UnitSystem $unitSystem): HeartRateUnit
    {
        return $unitSystem->getHeartRateUnit();
    }
}
