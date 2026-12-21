<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Form\Type;

use Closure;
use Runalyze\Metrics\Distance\Unit\AbstractDistanceUnit;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

class ElevationType extends AbstractUnitBasedType
{
    #[\Override]
    protected int $ViewPrecision = 0;

    /**
     * @param AbstractDistanceUnit|(Closure(): AbstractDistanceUnit) $elevationUnit
     */
    public function __construct(
        #[AutowireServiceClosure('app.unit_system.elevation')]
        AbstractDistanceUnit|Closure $elevationUnit
    ) {
        parent::__construct($elevationUnit);
    }

    public function transform(mixed $value): ?string
    {
        return parent::transform($value === null ? null : $value / 1000.00);
    }

    public function reverseTransform($value): mixed
    {
        if ($value === null) {
            return null;
        }

        return parent::reverseTransform((float) str_replace(',', '.', (string) $value) * 1000.00);
    }
}
