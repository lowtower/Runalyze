<?php

namespace Runalyze\View\Activity\Plot\Series;

use Runalyze\Calculation;
use Runalyze\Model\Trackdata;
use Runalyze\View\Activity;
use Symfony\Contracts\Translation\TranslatorInterface;

class Gradient extends ActivitySeries
{
    public const string COLOR = 'rgb(127,127,127)';

    /**
     * @param int $KernelWidth
     */
    public function __construct(
        Activity\Context $context,
        TranslatorInterface $translator,
        protected $KernelWidth = 20
    ) {
        parent::__construct($translator);
        $this->initOptions();
        $this->initDataWithRoute($context);
    }

    protected function initDataWithRoute(Activity\Context $context)
    {
        if (! $context->hasRoute() || ! $context->route()->hasElevations() || ! $context->hasTrackdata() || ! $context->trackdata()->has(Trackdata\Entity::DISTANCE)) {
            $this->Data = [];
            return;
        }

        $gradient = new Calculation\Route\Gradient();
        $gradient->setDataFrom($context->route(), $context->trackdata());
        $gradient->setMovingAverageKernel(new Calculation\Math\MovingAverage\Kernel\Uniform($this->KernelWidth));
        $gradient->calculate();

        $collector = new DataCollectorForArray($context->trackdata(), $gradient->getSeries());
        $this->Data = $collector->data();
        $this->XAxis = $collector->xAxis();
    }

    protected function initOptions()
    {
        $this->Label = $this->translator->trans('Gradient');
        $this->Color = self::COLOR;

        $this->UnitString = '%';
        $this->UnitDecimals = 1;

        $this->TickSize = 1;
        $this->TickDecimals = 0;

        $this->ShowAverage = false;
        $this->ShowMaximum = false;
        $this->ShowMinimum = false;
    }
}
