<?php

declare(strict_types=1);

/**
 * This file contains class::PaceAndHeartrate
 * @package Runalyze\View\Activity\Plot
 */

namespace Runalyze\View\Activity\Plot;

use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Plot for: Pace and heartrate
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Plot
 */
class PaceAndHeartrate extends ActivityPlot
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        Activity\Context $context,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($context, $translator);
    }

    protected function setKey()
    {
        $this->key = 'pacehr';
    }

    protected function initData(Activity\Context $context)
    {
        $allSeries = [
            new Series\Pace($context, $this->translator),
            new Series\Heartrate($context, $this->translator),
        ];

        $this->addMultipleSeries($allSeries);

        // #TSC add GAP, but not via addMultipleSeries, bacause yAxis must the same as the Pace series
        $GradeAdjustedPaceSeries = new Series\GradeAdjustedPace($context, $this->translator);
        $this->addSeries($GradeAdjustedPaceSeries, 1, false);

        $this->Plot->Options['legend']['hidden'] = [$GradeAdjustedPaceSeries->label()]; // hide GAP by default
    }
}
