<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Component\Activity\Value\Distance;
use App\Component\Unit\DistanceUnit;
use Closure;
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
