<?php

declare(strict_types=1);

namespace Runalyze\View\Activity\Plot\Series;

use Runalyze\Model\Trackdata\Entity as Trackdata;
use Runalyze\View\Activity;
use Symfony\Contracts\Translation\TranslatorInterface;

class BrakingGs extends ActivitySeries
{
    /**
     * @param bool $isLeft
     */
    public function __construct(
        Activity\Context $context,
        TranslatorInterface $translator,
        $isLeft = true
    ) {
        parent::__construct($translator);
        $this->initOptions($isLeft);
        $this->initData($context->trackdata(), $isLeft ? Trackdata::BRAKING_GS_LEFT : Trackdata::BRAKING_GS_RIGHT);
        $this->manipulateData();
    }

    protected function manipulateData()
    {
        $this->Data = array_filter($this->Data);
    }

    protected function initOptions($isLeft)
    {
        $this->Label = $this->translator->trans('Braking Gs') . ' (' . ($isLeft ? $this->translator->trans('left') : $this->translator->trans('right')) . ')';
        $this->Color = $isLeft ? 'rgb(241,64,41)' : 'rgb(190,13,0)';

        $this->UnitString = 'G';
        $this->UnitDecimals = 1;

        $this->TickSize = 0.2;
        $this->TickDecimals = 1;
    }
}
