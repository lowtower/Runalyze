<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\PaceFormatter;
use Runalyze\Metrics\Velocity\Unit\KilometerPerHour;
use Runalyze\Metrics\Velocity\Unit\MilesPerHour;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for speed
 *
 * @author Hannes Christiansen
 */
class Speed extends AbstractBox
{
    public function __construct(
        ActivityPresentationContext $Context,
        TranslatorInterface $translator
    ) {
        $unit = $Context->viewSettings()->distanceUnitSystem()->isImperial()
            ? new MilesPerHour()
            : new KilometerPerHour();
        $formatter = new PaceFormatter($unit);

        parent::__construct(
            $formatter->value($Context->dataview()->paceInSecondsPerKilometer()),
            $formatter->appendix(),
            $translator->trans('avg.') . ' ' . $translator->trans('Speed')
        );
    }
}
