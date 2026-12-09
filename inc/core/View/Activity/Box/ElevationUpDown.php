<?php

declare(strict_types=1);

/**
 * This file contains class::ElevationUpDown
 * @package Runalyze\View\Activity\Box
 */

namespace Runalyze\View\Activity\Box;

use Runalyze\Activity\Elevation as ElevationBase;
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
        \Runalyze\View\Activity\Context $Context,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        if ($Context->hasRoute()) {
            $upDown = '+' . ElevationBase::format($Context->route()->elevationUp(), false) . '/-' . ElevationBase::format($Context->route()->elevationDown(), false);
        } else {
            $upDown = '+' . ElevationBase::format($Context->activity()->elevation(), false) . '/-' . ElevationBase::format($Context->activity()->elevation(), false);
        }

        parent::__construct(
            $upDown,
            Configuration::General($this->translator)->distanceUnitSystem()->elevationUnit(),
            $this->translator->trans('Elevation up/down')
        );
    }
}
