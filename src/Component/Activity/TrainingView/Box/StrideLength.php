<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Box;

use App\Component\Activity\ActivityPresentationContext;

/**
 * Boxed value for stride length
 *
 * @author Hannes Christiansen
 */
class StrideLength extends ValueBox
{
    public function __construct(ActivityPresentationContext $Context)
    {
        parent::__construct(
            $Context->dataview()
                ->strideLength()
        );
    }
}
