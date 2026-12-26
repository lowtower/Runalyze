<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\PaceFormatter;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for pace alternative (instead of speed, if pace is already in a decimal unit)
 *
 * @author Hannes Christiansen
 */
class PaceAlternative extends AbstractBox
{
    public function __construct(
        ActivityPresentationContext $Context,
        TranslatorInterface $translator
    ) {
        $unit = $Context->viewSettings()->distanceUnitSystem()->isImperial()
            ? PaceUnit::SecondsPerMile
            : PaceUnit::SecondsPerKilometer;
        $formatter = new PaceFormatter($unit);

        parent::__construct(
            $formatter->value($Context->dataview()->paceInSecondsPerKilometer()),
            $formatter->appendix(),
            $translator->trans('avg.') . ' ' . $translator->trans('Pace')
        );
    }
}
