<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Box;

use App\Component\Activity\ActivityPresentationContext;

/**
 * Boxed value for Wind Speed
 *
 * @author Hannes Christiansen
 * @author Michael Pohl
 */
class WeatherWindSpeed extends ValueBox
{
    public function __construct(ActivityPresentationContext $Context)
    {
        parent::__construct(
            $Context->dataview()
                ->weather()
                ->windSpeed()
        );
    }
}
