<?php

declare(strict_types=1);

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
class Smo2AndThb extends ActivityPlot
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
        $this->key = 'smo2andthb';
    }

    protected function initData(Activity\Context $context)
    {
        $this->addSeries(new Series\Smo2($context, $this->translator), 1);
        $this->addSeries(new Series\Smo2($context, $this->translator, 1), 1, false);
        $this->addSeries(new Series\Thb($context, $this->translator), 2);
        $this->addSeries(new Series\Thb($context, $this->translator, 1), 2, false);
    }
}
