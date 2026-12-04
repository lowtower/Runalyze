<?php

/**
 * This file contains class::Power
 * @package Runalyze\View\Activity\Plot
 */

namespace Runalyze\View\Activity\Plot;

use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Plot for: Power
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Plot
 */
class Power extends ActivityPlot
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
        $this->key = 'power';
    }

    protected function initData(Activity\Context $context)
    {
        /** @var \Runalyze\View\Plot\Series[] $allSeries */
        $allSeries = [
            new Series\Elevation($context, $this->translator),
            new Series\Gradient($context, $this->translator),
            new Series\Power($context, $this->translator),
            new Series\TimeSeries($context, $this->translator),
            new Series\DistanceSeries($context, $this->translator),
        ];

        $this->addMultipleSeries($allSeries);

        $allSeries[1]->hideIn($this);
        $allSeries[3]->hideIn($this);
        $allSeries[4]->hideIn($this);
    }
}
