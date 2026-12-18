<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Helper;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\CardinalDirection;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for Wind Degree
 *
 * @author Hannes Christiansen
 * @author Michael Pohl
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
            Helper::Unknown($CardinalDirection . ' / ' . $WindDirection->string(false), '-'),
            $WindDirection->unit(),
            $WindDirection->label()
        );
    }
}
