<?php

declare(strict_types=1);

/**
 * This file contains class::Pace
 * @package Runalyze\View\Activity\Plot
 */

namespace Runalyze\View\Activity\Plot;

use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Plot for: Pace
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Plot
 */
class Pace extends ActivityPlot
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
        $this->key = 'pace';
    }

    protected function initData(Activity\Context $context)
    {
        $CumulativeSeries = new Series\PaceCumulativeAverage($context, $this->translator);
        $GradeAdjustedPaceSeries = new Series\GradeAdjustedPace($context, $this->translator);

        $this->addSeries(new Series\Pace($context, $this->translator));
        $this->addSeries($CumulativeSeries, 1, false);
        $this->addSeries($GradeAdjustedPaceSeries, 1, false);

        $this->Plot->Options['legend']['hidden'] = [$CumulativeSeries->label(), $GradeAdjustedPaceSeries->label()];
    }
}
