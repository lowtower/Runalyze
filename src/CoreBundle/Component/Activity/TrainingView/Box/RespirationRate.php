<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;

class RespirationRate extends AbstractBox
{
    public function __construct(ActivityPresentationContext $context)
    {
        parent::__construct(
            (string) $context->activity()
                ->avgRespirationRate(),
            'brpm',
            '&empty; Atemfrequenz',
            '',
            'respiration'
        );
    }
}
