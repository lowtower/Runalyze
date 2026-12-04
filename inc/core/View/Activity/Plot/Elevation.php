<?php

/**
 * This file contains class::Elevation
 * @package Runalyze\View\Activity\Plot
 */

namespace Runalyze\View\Activity\Plot;

use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Plot for: Elevation
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Plot
 */
class Elevation extends ActivityPlot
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
        $this->key = 'elevation';
    }

    protected function initData(Activity\Context $context)
    {
        /** @var \Runalyze\View\Plot\Series[] $allSeries */
        $allSeries = [
            new Series\Elevation($context, $this->translator),
            new Series\Gradient($context, $this->translator),
        ];

        $this->addMultipleSeries($allSeries);
    }
}
