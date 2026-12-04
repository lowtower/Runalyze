<?php

declare(strict_types=1);

namespace Runalyze\View\Activity\Plot;

use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity;
use Symfony\Contracts\Translation\TranslatorInterface;

class PronationExcursion extends ActivityPlot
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
        $this->key = 'pronation_excursion';
    }

    protected function initData(Activity\Context $context)
    {
        $this->addSeries(new Series\PronationExcursion($context, $this->translator, true), 1);
        $this->addSeries(new Series\PronationExcursion($context, $this->translator, false), 1);
    }
}
