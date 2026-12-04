<?php

declare(strict_types=1);

/**
 * This file contains class::GroundContactBalance
 * @package Runalyze\View\Activity\Plot
 */

namespace Runalyze\View\Activity\Plot;

use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Plot for: Ground contact balance
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Plot
 */
class GroundContactBalance extends ActivityPlot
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
        $this->key = 'groundcontact_balance';
    }

    protected function initData(Activity\Context $context)
    {
        $this->addSeries(
            new Series\GroundContactBalance($context, $this->translator)
        );
    }
}
