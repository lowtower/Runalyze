<?php

declare(strict_types=1);

/**
 * This file contains class::WeatherHumidity
 * @package Runalyze\View\Activity\Box
 */

namespace Runalyze\View\Activity\Box;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;

/**
 * Boxed value for Humidity
 *
 * @author Hannes Christiansen
 * @author Michael Pohl
 * @package Runalyze\View\Activity\Box
 */
class WeatherHumidity extends ValueBox
{
    public function __construct(ActivityPresentationContext $Context)
    {
        parent::__construct(
            $Context->dataview()
                ->weather()
                ->humidity()
        );
    }
}
