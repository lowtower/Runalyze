<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;

/**
 * Boxed value for Pressure
 *
 * @author Hannes Christiansen
 * @author Michael Pohl
 */
class WeatherPressure extends ValueBox
{
    public function __construct(ActivityPresentationContext $Context)
    {
        parent::__construct(
            $Context->dataview()
                ->weather()
                ->pressure()
        );
    }
}
