<?php

/**
 * This file contains class::Elevation
 * @package Runalyze\View\Activity\Plot\Series
 */

namespace Runalyze\View\Activity\Plot\Series;

use Runalyze\Configuration;
use Runalyze\Model\Route\Entity as Route;
use Runalyze\Parameter\Application\DistanceUnitSystem;
use Runalyze\View\Activity;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Plot for: Elevation
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Plot\Series
 */
class Elevation extends ActivitySeries
{
    public const string COLOR = 'rgb(227,217,187)';

    /**
     * @var bool
     */
    protected $ShowAsFilledLine = true;

    /**
     * Create series
     */
    public function __construct(
        Activity\Context $context,
        TranslatorInterface $translator,
        bool $forceOriginal = false
    ) {
        parent::__construct($translator);
        $this->initOptions();
        $this->initDataWithRoute($context, $forceOriginal);
    }

    /**
     * Init data
     */
    protected function initDataWithRoute(Activity\Context $context, bool $forceOriginal)
    {
        if (! $context->hasRoute()) {
            $this->Data = [];
            return;
        }

        $key = $context->route()
            ->hasCorrectedElevations() && ! $forceOriginal ? Route::ELEVATIONS_CORRECTED : Route::ELEVATIONS_ORIGINAL;

        if (! $context->route()->has($key)) {
            $this->Data = [];
            return;
        }

        $Collector = new DataCollectorWithRoute($context->trackdata(), $key, $context->route(), $this->translator);
        $this->Data = $Collector->data();
        $this->XAxis = $Collector->xAxis();

        $this->manipulateData();
    }

    /**
     * Manipulate data for correct unit
     */
    protected function manipulateData()
    {
        $UnitSystem = Configuration::General($this->translator)->distanceUnitSystem();

        if ($UnitSystem->isImperial()) {
            $this->Data = array_map(fn ($value): float => round($value * DistanceUnitSystem::FEET_MULTIPLIER / 1000), $this->Data);
        }
    }

    protected function initOptions()
    {
        $this->Label = $this->translator->trans('Elevation');
        $this->Color = self::COLOR;

        $this->UnitString = Configuration::General($this->translator)->distanceUnitSystem()->elevationUnit();
        $this->UnitDecimals = 0;

        $this->TickSize = 10;
        $this->TickDecimals = 0;

        $this->ShowAverage = false;
        $this->ShowMaximum = true;
        $this->ShowMinimum = true;
    }

    /**
     * Add to plot
     * @param bool $addAnnotations [optional]
     */
    public function addTo(\Plot $Plot, ?int $yAxis, bool $addAnnotations = true): void
    {
        if ($this->Data === []) {
            return;
        }

        parent::addTo($Plot, $yAxis, $addAnnotations);

        $min = min($this->Data);
        $max = max($this->Data);

        if ($max - $min <= 50) {
            $minLimit = $min - 20;
            $maxLimit = $max + 20;
        } else {
            $minLimit = $min;
            $maxLimit = $max;
        }

        $Plot->setYLimits($yAxis, $minLimit, $maxLimit, true);

        if ($this->ShowAsFilledLine) {
            $Plot->setLinesFilled([$yAxis - 1]);
        }
    }

    /**
     * @return array<int, mixed> array($min, $max)
     */
    public function limits(): array
    {
        return [
            min($this->Data),
            max($this->Data),
        ];
    }

    /**
     * @param bool $flag
     */
    public function showAsFilledLine($flag = true): void
    {
        $this->ShowAsFilledLine = $flag;
    }
}
