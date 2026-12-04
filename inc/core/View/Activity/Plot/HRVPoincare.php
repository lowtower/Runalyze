<?php

declare(strict_types=1);

/**
 * This file contains class::HRVPoincare
 * @package Runalyze\View\Activity\Plot
 */

namespace Runalyze\View\Activity\Plot;

use Runalyze\Calculation\HRV\PoincareCollector;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Poincare plot for hrv data
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Plot
 */
class HRVPoincare extends ActivityPlot
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        Activity\Context $context,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($context, $translator);
    }

    /**
     * Use standard x-axis?
     */
    #[\Override]
    protected bool $useStandardXaxis = false;

    protected int $PointSize = 1;

    protected function setKey()
    {
        $this->key = 'hrvpoincare';
    }

    protected function initData(Activity\Context $context)
    {
        $Collector = new PoincareCollector($context->hrv());
        $this->Data = $Collector->data();

        if ($this->Data === []) {
            return;
        }

        $this->Plot->Data[] = [
            'label' => $this->translator->trans('R-R interval') . ' n+1',
            'color' => 'rgb(0,0,0)',
            'data' => $Collector->data(),
        ];

        // TODO: ensure symmetric x-/y-axis

        $this->Plot->addYUnit(1, 'ms');
        $this->Plot->setXUnit('ms');
        $this->Plot->setXLabel($this->translator->trans('R-R interval') . ' n');
        $this->Plot->smoothing(false);
        $this->Plot->showPoints();

        $this->Plot->PlotOptions['allowSelection'] = false;
    }
}
