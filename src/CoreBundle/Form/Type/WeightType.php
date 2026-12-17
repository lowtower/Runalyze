<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Form\Type;

use Closure;
use Runalyze\Metrics\Weight\Unit\AbstractWeightUnit;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

class WeightType extends AbstractUnitBasedType
{
    #[\Override]
    protected int $ViewPrecision = 1;

    /**
     * @param AbstractWeightUnit|(Closure(): AbstractWeightUnit) $weightUnit
     */
    public function __construct(
        #[AutowireServiceClosure('app.unit_system.weight')]
        AbstractWeightUnit|Closure $weightUnit
    ) {
        parent::__construct($weightUnit);
    }
}
