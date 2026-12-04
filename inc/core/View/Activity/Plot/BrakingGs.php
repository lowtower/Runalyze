<?php

declare(strict_types=1);

namespace Runalyze\View\Activity\Plot;

use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity;
use Symfony\Contracts\Translation\TranslatorInterface;

class BrakingGs extends ActivityPlot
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
        $this->key = 'braking_gs';
    }

    protected function initData(Activity\Context $context)
    {
        $this->addSeries(new Series\BrakingGs($context, $this->translator, true), 1);
        $this->addSeries(new Series\BrakingGs($context, $this->translator, false), 1);
    }
}
