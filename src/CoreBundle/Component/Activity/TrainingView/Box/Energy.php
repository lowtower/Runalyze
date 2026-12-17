<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;

/**
 * Boxed value for energy
 *
 * @author Hannes Christiansen
 * @author Michael Pohl
 */
class Energy extends ValueBox
{
    public function __construct(
        ActivityPresentationContext $Context
    ) {
        parent::__construct(
            $Context->dataview()->energy()
        );
    }
}
