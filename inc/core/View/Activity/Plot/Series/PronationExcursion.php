<?php

declare(strict_types=1);

namespace Runalyze\View\Activity\Plot\Series;

use Runalyze\Model\Trackdata\Entity as Trackdata;
use Runalyze\View\Activity;
use Symfony\Contracts\Translation\TranslatorInterface;

class PronationExcursion extends ActivitySeries
{
    public function __construct(
        Activity\Context $context,
        TranslatorInterface $translator,
        bool $isLeft = true
    ) {
        parent::__construct($translator);
        $this->initOptions($isLeft);
        $this->initData($context->trackdata(), $isLeft ? Trackdata::PRONATION_EXCURSION_LEFT : Trackdata::PRONATION_EXCURSION_RIGHT);
        $this->manipulateData();
    }

    protected function manipulateData()
    {
        $this->Data = array_filter($this->Data);
    }

    protected function initOptions(bool $isLeft)
    {
        $this->Label = $this->translator->trans('Pronation excursion') . ' (' . ($isLeft ? $this->translator->trans('left') : $this->translator->trans('right')) . ')';
        $this->Color = $isLeft ? 'rgb(234,46,195)' : 'rgb(183,0,144)';

        $this->UnitString = '°';
        $this->UnitDecimals = 1;

        $this->TickSize = 1;
        $this->TickDecimals = 0;
    }
}
