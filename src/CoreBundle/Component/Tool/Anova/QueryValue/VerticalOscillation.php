<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Tool\Anova\QueryValue;

use Runalyze\Bundle\CoreBundle\Component\Configuration\UnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Unit\LinearUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\UnitInterface;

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
