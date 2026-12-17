<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Box;

use Runalyze\Activity\Elevation as ElevationBase;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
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
        $upDown = '+' . new ElevationBase($up, $unit, $translator)->string(false) . '/-' . new ElevationBase($down, $unit, $translator)->string(false);

        parent::__construct(
            $upDown,
            $unit->elevationUnit(),
            $translator->trans('Elevation up/down')
        );
    }
}
