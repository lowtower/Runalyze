<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Box;

use App\Component\Activity\ActivityPresentationContext;

class TotalCycles extends AbstractBox
{
    public function __construct(ActivityPresentationContext $context)
    {
        parent::__construct(
            (string) $context->activity()
                ->totalCycles(),
            '',
            'Cycles'
        );
    }
}
