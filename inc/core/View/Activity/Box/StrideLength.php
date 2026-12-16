<?php

declare(strict_types=1);

/**
 * This file contains class::StrideLength
 * @package Runalyze\View\Activity\Box
 */

namespace Runalyze\View\Activity\Box;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;


/**
 * Boxed value for stride length
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Box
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
