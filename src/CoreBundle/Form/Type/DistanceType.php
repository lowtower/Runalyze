<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Form\Type;

use Closure;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Distance;
use Runalyze\Bundle\CoreBundle\Component\Unit\DistanceUnit;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

class DistanceType extends AbstractUnitBasedType
{
    /**
     * @param DistanceUnit|(Closure(): DistanceUnit) $distanceUnit
     */
    public function __construct(
        #[AutowireServiceClosure('app.unit_system.distance')]
        DistanceUnit|Closure $distanceUnit
    ) {
        parent::__construct($distanceUnit);

        // #TSC set the same precision as other parts
        $this->ViewPrecision = Distance::DEFAULT_DECIMALS;
    }
}
