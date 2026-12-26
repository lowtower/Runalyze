<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Component\Unit\WeightUnit;
use Closure;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

class WeightType extends AbstractUnitBasedType
{
    #[\Override]
    protected int $ViewPrecision = 1;

    /**
     * @param WeightUnit|(Closure(): WeightUnit) $weightUnit
     */
    public function __construct(
        #[AutowireServiceClosure('app.unit_system.weight')]
        WeightUnit|Closure $weightUnit
    ) {
        parent::__construct($weightUnit);
    }
}
