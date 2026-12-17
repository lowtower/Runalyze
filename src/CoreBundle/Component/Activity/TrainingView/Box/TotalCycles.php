<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;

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
