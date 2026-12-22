<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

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
        $degrees = $WindDirection->value();
        parent::__construct(
            $degrees === null ? '-' : CardinalDirection::getDirection($degrees, $translator) . ' / ' . $WindDirection->string(false),
            $WindDirection->unit(),
            $WindDirection->label()
        );
    }
}
