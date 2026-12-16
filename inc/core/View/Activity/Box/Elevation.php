<?php

declare(strict_types=1);

/**
 * This file contains class::Elevation
 * @package Runalyze\View\Activity\Box
 */

namespace Runalyze\View\Activity\Box;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;


/**
 * Boxed value for elevation
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Box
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
