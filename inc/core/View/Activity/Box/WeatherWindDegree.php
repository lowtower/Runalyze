<?php

declare(strict_types=1);

/**
 * This file contains class::WeatherWindDegree
 * @package Runalyze\View\Activity\Box
 */

namespace Runalyze\View\Activity\Box;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Data\Weather\CardinalDirection;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for Wind Degree
 *
 * @author Hannes Christiansen
 * @author Michael Pohl
 * @package Runalyze\View\Activity\Box
 */
class WeatherWindDegree extends AbstractBox
{
    public function __construct(
        ActivityPresentationContext $Context,
        TranslatorInterface $translator
    ) {
        $WindDirection = $Context->dataview()
            ->weather()
            ->windDegree();
        $CardinalDirection = CardinalDirection::getDirection($WindDirection->value(), $translator);
        parent::__construct(
            \Helper::Unknown($CardinalDirection . ' / ' . $WindDirection->string(false), '-'),
            $WindDirection->unit(),
            $WindDirection->label()
        );
    }
}
