<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Form\Type;

use Closure;
use Runalyze\Metrics\Energy\Unit\AbstractEnergyUnit;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

class EnergyType extends AbstractUnitBasedType
{
    #[\Override]
    protected int $ViewPrecision = 0;

    /**
     * @param AbstractEnergyUnit|(Closure(): AbstractEnergyUnit) $energyUnit
     */
    public function __construct(
        #[AutowireServiceClosure('app.unit_system.energy')]
        AbstractEnergyUnit|Closure $energyUnit
    ) {
        parent::__construct($energyUnit);
    }
}
