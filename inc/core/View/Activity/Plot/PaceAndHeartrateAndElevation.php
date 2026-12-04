<?php

/**
 * This file contains class::PaceAndHeartrateAndElevation
 * @package Runalyze\View\Activity\Plot
 */

namespace Runalyze\View\Activity\Plot;

use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Plot for: Pace and heartrate and elevation
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Plot
 */
class PaceAndHeartrateAndElevation extends ActivityPlot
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
        $this->key = 'pacehrelevation';
    }

    protected function initData(Activity\Context $context)
    {
        $Gradient = new Series\Gradient($context, $this->translator);
        /** @var \Runalyze\View\Plot\Series[] $allSeries */
        $allSeries = [
            new Series\Elevation($context, $this->translator),
            $Gradient,
            new Series\Heartrate($context, $this->translator),
            new Series\Pace($context, $this->translator),
        ];

        $this->addMultipleSeries($allSeries);

        // #TSC add GAP, but not via addMultipleSeries, bacause yAxis must the same as the Pace series
        $GradeAdjustedPaceSeries = new Series\GradeAdjustedPace($context, $this->translator);
        $this->addSeries($GradeAdjustedPaceSeries, 4, false);

        $this->Plot->Options['legend']['hidden'] = [$Gradient->label(), $GradeAdjustedPaceSeries->label()]; // hide by default
    }
}
