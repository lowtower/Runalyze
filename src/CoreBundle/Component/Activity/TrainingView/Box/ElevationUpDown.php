<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Elevation;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for elevation up/down
 *
 * @author Hannes Christiansen
 */
class ElevationUpDown extends AbstractBox
{
    public function __construct(
        ActivityPresentationContext $Context,
        TranslatorInterface $translator
    ) {
        $unit = $Context->viewSettings()->distanceUnitSystem();
        $up = $Context->hasRoute() ? $Context->route()->elevationUp() : $Context->activity()->elevation();
        $down = $Context->hasRoute() ? $Context->route()->elevationDown() : $Context->activity()->elevation();
        $upDown = '+' . Elevation::format($up, false, $unit) . '/-' . Elevation::format($down, false, $unit);

        parent::__construct(
            $upDown,
            $unit->elevationUnit(),
            $translator->trans('Elevation up/down')
        );
    }
}
