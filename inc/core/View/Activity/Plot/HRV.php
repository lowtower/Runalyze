<?php

declare(strict_types=1);

/**
 * This file contains class::HRV
 * @package Runalyze\View\Activity\Plot
 */

namespace Runalyze\View\Activity\Plot;

use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Plot for hrv data
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Plot
 */
class HRV extends ActivityPlot
{
    /**
     * Use standard x-axis?
     */
    #[\Override]
    protected bool $useStandardXaxis = false;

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
        $this->key = 'hrv';
    }

    protected function initData(Activity\Context $context)
    {
        $this->addSeries(
            new Series\HRVwithoutAnomalies($context, $this->translator)
        );

        $this->Plot->PlotOptions['allowSelection'] = false;
    }
}
