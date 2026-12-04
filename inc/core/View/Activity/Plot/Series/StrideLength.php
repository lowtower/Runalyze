<?php

declare(strict_types=1);

/**
 * This file contains class::StrideLength
 * @package Runalyze\View\Activity\Plot\Series
 */

namespace Runalyze\View\Activity\Plot\Series;

use Runalyze\Configuration;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Runalyze\Parameter\Application\DistanceUnitSystem;
use Runalyze\View\Activity;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Plot for: stride length
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Plot\Series
 */
class StrideLength extends ActivityPointSeries
{
    public const string COLOR = 'rgb(41,128,185)';

    /**
     * Create series
     */
    public function __construct(
        Activity\Context $context,
        TranslatorInterface $translator
    ) {
        parent::__construct($translator);
        $this->initOptions();
        $this->initData($context->trackdata());
        $this->manipulateData();
        $this->setManualAverage($context->activity()->strideLength());
    }

    /**
     * @param string|bool $key
     * @param bool $fillGaps try to fill gaps (zero values)
     */
    protected function initData(Trackdata $trackdata, $key = false, $fillGaps = false)
    {
        $Collector = new DataCollectorForStrideLength($trackdata);

        $this->Data = $Collector->data();
        $this->XAxis = $Collector->xAxis();
    }

    protected function initOptions()
    {
        $this->Label = $this->translator->trans('Stride length');
        $this->Color = self::COLOR;

        $this->UnitString = Configuration::General($this->translator)->distanceUnitSystem()->strideLengthUnit();
        $this->UnitDecimals = 2;

        $this->TickSize = 1;
        $this->TickDecimals = 1;

        $this->ShowAverage = true;
        $this->ShowMaximum = false;
        $this->ShowMinimum = false;
    }

    protected function manipulateData()
    {
        $UnitSystem = Configuration::General($this->translator)->distanceUnitSystem();

        if ($UnitSystem->isImperial()) {
            $factor = DistanceUnitSystem::FEET_MULTIPLIER / 1000 / 100;
        } else {
            $factor = 1 / 100;
        }

        $this->Data = array_map(fn ($value): float => $value * $factor, $this->Data);
    }
}
