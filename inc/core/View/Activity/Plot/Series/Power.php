<?php

declare(strict_types=1);

/**
 * This file contains class::Power
 * @package Runalyze\View\Activity\Plot\Series
 */

namespace Runalyze\View\Activity\Plot\Series;

use Runalyze\Model\Trackdata\Entity as Trackdata;
use Runalyze\View\Activity;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Plot for: Power
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Plot\Series
 */
class Power extends ActivitySeries
{
    public const string COLOR = 'rgb(0,136,0)';

    /**
     * Create series
     */
    public function __construct(
        Activity\Context $context,
        TranslatorInterface $translator
    ) {
        parent::__construct($translator);
        $this->initOptions();
        $this->initData($context->trackdata(), Trackdata::POWER);
        $this->setManualAverage($context->activity()->power());
    }

    protected function initOptions()
    {
        $this->Label = $this->translator->trans('Power');
        $this->Color = self::COLOR;

        $this->UnitString = 'W';
        $this->UnitDecimals = 0;

        $this->TickSize = 10;
        $this->TickDecimals = 0;

        $this->ShowAverage = true;
        $this->ShowMaximum = false;
        $this->ShowMinimum = false;
    }
}
