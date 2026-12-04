<?php

/**
 * This file contains class::Temperature
 * @package Runalyze\View\Activity\Plot\Series
 */

namespace Runalyze\View\Activity\Plot\Series;

use Runalyze\Configuration;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Runalyze\View\Activity;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Plot for: Temperature
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Plot\Series
 */
class Temperature extends ActivitySeries
{
    public const string COLOR = 'rgb(100,0,200)';

    /**
     * Create series
     */
    public function __construct(
        Activity\Context $context,
        TranslatorInterface $translator
    ) {
        parent::__construct($translator);
        $this->initOptions();
        $this->initData($context->trackdata(), Trackdata::TEMPERATURE);
        $this->manipulateData();
    }

    protected function initOptions()
    {
        $this->Label = $this->translator->trans('Temperature');
        $this->Color = self::COLOR;

        $this->UnitString = Configuration::General($this->translator)->temperatureUnit()->unit();
        $this->UnitDecimals = 1;

        $this->TickSize = 10;
        $this->TickDecimals = 0;

        $this->ShowAverage = true;
        $this->ShowMaximum = false;
        $this->ShowMinimum = false;
    }

    protected function manipulateData()
    {
        $temperatureUnit = Configuration::General($this->translator)->temperatureUnit();

        if ($temperatureUnit->isFahrenheit()) {
            $this->Data = array_map(fn ($value): float => round($value * 1.8 + 32.0, 1), $this->Data);
        }
    }

    /**
     * Average
     * @param int $decimals [optional]
     */
    protected function avg(int $decimals = 1): float
    {
        return parent::avg($decimals);
    }
}
