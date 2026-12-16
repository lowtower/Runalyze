<?php

declare(strict_types=1);

/**
 * This file contains class::ElevationUpDown
 * @package Runalyze\View\Activity\Box
 */

namespace Runalyze\View\Activity\Box;

use Runalyze\Activity\Elevation as ElevationBase;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Configuration;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for elevation up/down
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Box
 */
class ElevationUpDown extends AbstractBox
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ActivityPresentationContext $Context,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        $unit = $Context->configuration()?->getGeneral()->getDistanceUnitSystem() ?? Configuration::General($this->translator)->distanceUnitSystem();
        $up = $Context->hasRoute() ? $Context->route()->elevationUp() : $Context->activity()->elevation();
        $down = $Context->hasRoute() ? $Context->route()->elevationDown() : $Context->activity()->elevation();
        $upDown = '+' . new ElevationBase($up, $unit, $this->translator)->string(false) . '/-' . new ElevationBase($down, $unit, $this->translator)->string(false);

        parent::__construct(
            $upDown,
            $unit->elevationUnit(),
            $this->translator->trans('Elevation up/down')
        );
    }
}
