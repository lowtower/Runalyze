<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Component\Unit\EnergyUnit;
use Closure;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

class EnergyType extends AbstractUnitBasedType
{
    #[\Override]
    protected int $ViewPrecision = 0;

    /**
     * @param EnergyUnit|(Closure(): EnergyUnit) $energyUnit
     */
    public function __construct(
        #[AutowireServiceClosure('app.unit_system.energy')]
        EnergyUnit|Closure $energyUnit
    ) {
        parent::__construct($energyUnit);
    }
}
