<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Box;

use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\Value\PoolLength as PoolLengthValue;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for pool length
 *
 * @author Hannes Christiansen
 */
class PoolLength extends ValueBox
{
    public function __construct(
        ActivityPresentationContext $Context,
        TranslatorInterface $translator
    ) {
        parent::__construct(
            new PoolLengthValue($translator, $Context->swimdata()->poollength(), $Context->viewSettings()->distanceUnitSystem())
        );
    }
}
