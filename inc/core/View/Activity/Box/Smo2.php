<?php

/**
 * This file contains class::RPE
 * @package Runalyze\View\Activity\Box
 */

namespace Runalyze\View\Activity\Box;

use Runalyze\Calculation\Distribution\TrackdataAverages;
use Runalyze\Model\Trackdata;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity\Context;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Boxed value for Smo2
 *
 * @author Michael Pohl
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Box
 */
class Smo2 extends AbstractBox
{
    protected readonly TranslatorInterface $translator;

    public function __construct(
        Context $Context,
        ?TranslatorInterface $translator = null,
        $sensorIndex = 0
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        if ($sensorIndex == 1) {
            $trackdataKey = Trackdata\Entity::SMO2_1;
            $label = $this->translator->trans('SmO2') . ' (2)';
        } else {
            $trackdataKey = Trackdata\Entity::SMO2_0;
            $label = $this->translator->trans('SmO2');
        }

        $value = new TrackdataAverages($Context->trackdata(), [$trackdataKey]);
        parent::__construct(
            (string) round($value->average($trackdataKey), 2),
            '%',
            $label
        );
        $this->defineAsFloatingBlock('w50');
    }
}
