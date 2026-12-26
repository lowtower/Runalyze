<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Box;

use App\Component\Activity\ActivityPresentationContext;

/**
 * Boxed value for elevation
 *
 * @author Hannes Christiansen
 */
class Elevation extends ValueBox
{
    public function __construct(ActivityPresentationContext $Context)
    {
        parent::__construct(
            $Context->dataview()
                ->elevation()
        );
    }
}
