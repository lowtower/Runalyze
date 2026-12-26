<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Form\Type;

use Closure;
use Runalyze\Bundle\CoreBundle\Component\Unit\EnergyUnit;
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
