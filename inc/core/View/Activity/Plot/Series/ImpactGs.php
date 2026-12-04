<?php

declare(strict_types=1);

namespace Runalyze\View\Activity\Plot\Series;

use Runalyze\Model\Trackdata\Entity as Trackdata;
use Runalyze\View\Activity;
use Symfony\Contracts\Translation\TranslatorInterface;

class ImpactGs extends ActivitySeries
{
    public function __construct(
        Activity\Context $context,
        TranslatorInterface $translator,
        bool $isLeft = true
    ) {
        parent::__construct($translator);
        $this->initOptions($isLeft);
        $this->initData($context->trackdata(), $isLeft ? Trackdata::IMPACT_GS_LEFT : Trackdata::IMPACT_GS_RIGHT);
        $this->manipulateData();
    }

    protected function manipulateData()
    {
        $this->Data = array_filter($this->Data);
    }

    protected function initOptions(bool $isLeft)
    {
        $this->Label = $this->translator->trans('Impact Gs') . ' (' . ($isLeft ? $this->translator->trans('left') : $this->translator->trans('right')) . ')';
        $this->Color = $isLeft ? 'rgb(98,182,0)' : 'rgb(47,131,0)';

        $this->UnitString = 'G';
        $this->UnitDecimals = 1;

        $this->TickSize = 0.2;
        $this->TickDecimals = 1;
    }
}
