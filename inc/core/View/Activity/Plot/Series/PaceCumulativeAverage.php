<?php

/**
 * This file contains class::PaceCumulativeAverage
 * @package Runalyze\View\Activity\Plot\Series
 */

namespace Runalyze\View\Activity\Plot\Series;

use Runalyze\Calculation\Math\MovingAverage;
use Runalyze\View\Activity;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Plot for: Pace (with cumulative moving average)
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Plot\Series
 */
class PaceCumulativeAverage extends Pace
{
    public const string COLOR = 'rgb(200,200,255)';

    #[\Override]
    protected bool $adjustAxis = false;

    /**
     * Create series
     */
    public function __construct(
        Activity\Context $context,
        TranslatorInterface $translator
    ) {
        $internalContext = clone $context;

        $this->adjustTrackdata($internalContext);

        parent::__construct($internalContext, $translator);
    }

    protected function initOptions()
    {
        parent::initOptions();

        $this->Label = $this->translator->trans('Moving average');
        $this->Color = self::COLOR;
    }

    /**
     * Calculate cumulative moving average
     */
    protected function adjustTrackdata(Activity\Context $context)
    {
        $MovingAverage = new MovingAverage\Cumulative($context->trackdata()->pace(), $context->trackdata()->distance());
        $MovingAverage->calculate();

        $context->trackdata()
            ->setTheoreticalPace($MovingAverage->movingAverage());
    }
}
