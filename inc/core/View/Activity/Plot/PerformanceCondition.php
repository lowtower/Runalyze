<?php

declare(strict_types=1);

/**
 * This file contains class::PerformanceCondition
 * @package Runalyze\View\Activity\Plot
 */

namespace Runalyze\View\Activity\Plot;

use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Plot for: PerformanceCondition
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Plot
 */
class PerformanceCondition extends ActivityPlot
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
        $this->key = 'performancecondition';
    }

    protected function initData(Activity\Context $context)
    {
        $this->addSeries(
            new Series\PerformanceCondition($context, $this->translator)
        );
    }
}
