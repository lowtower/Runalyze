<?php

/**
 * This file contains class::ElevationAlgorithms
 * @package Runalyze\View\Activity\Plot
 */

namespace Runalyze\View\Activity\Plot;

use Runalyze\Calculation;
use Runalyze\Configuration;
use Runalyze\Model\Trackdata;
use Runalyze\Parameter\Application\DistanceUnitSystem;
use Runalyze\Parameter\Application\ElevationMethod;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity;
use Runalyze\View\Plot\Series as PlotSeries;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Plot for: Elevation algorithms
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Plot
 */
class ElevationAlgorithms extends ActivityPlot
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        Activity\Context $context,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($context, $translator);
    }

    protected $Context;

    /**
     * @var int|bool
     */
    protected $Min = false;

    /**
     * @var int|bool
     */
    protected $Max = false;

    protected function setKey()
    {
        $this->key = 'elevation-algorithms';
    }

    protected function initData(Activity\Context $context)
    {
        $this->Context = $context;

        $this->addSeries($this->seriesForCorrectedData(), 1, false);

        if ($context->route()->hasCorrectedElevations() && $context->route()->hasOriginalElevations()) {
            $this->addSeries($this->seriesForOriginalData(), 1, false);
        }

        $this->addSeries($this->seriesForThreshold(), 1, false);
        $this->addSeries($this->seriesForDouglasPeucker(), 1, false);

        foreach (array_keys($this->Plot->Data) as $key) {
            $this->Plot->Data[$key]['curvedLines'] = [
                'apply' => false,
            ];
        }

        $this->setAxisLimits();
    }

    protected function seriesForCorrectedData(): Activity\Plot\Series\Elevation
    {
        $Series = new Series\Elevation($this->Context, $this->translator);

        $this->updateLimits($Series->limits());

        return $Series;
    }

    protected function seriesForOriginalData(): Activity\Plot\Series\Elevation
    {
        $Series = new Series\Elevation($this->Context, $this->translator, true);
        $Series->setColor('#ccc');
        $Series->setLabel($this->translator->trans('Original data'));

        $this->updateLimits($Series->limits());

        return $Series;
    }

    protected function seriesForThreshold(): \Runalyze\View\Plot\Series
    {
        $Series = new PlotSeries($this->translator);
        $Series->setColor('#008');
        $Series->setLabel($this->translator->trans('Threshold'));
        $Series->setData($this->constructPlotDataFor(ElevationMethod::THRESHOLD));

        return $Series;
    }

    protected function seriesForDouglasPeucker(): \Runalyze\View\Plot\Series
    {
        $Series = new PlotSeries($this->translator);
        $Series->setColor('#800');
        $Series->setLabel($this->translator->trans('Douglas-Peucker'));
        $Series->setData($this->constructPlotDataFor(ElevationMethod::DOUGLAS_PEUCKER));

        return $Series;
    }

    /**
     * Construct plot data
     * @param mixed $algorithm
     * @param int|bool $threshold
     */
    protected function constructPlotDataFor($algorithm, $threshold = false): array
    {
        $Method = new ElevationMethod($this->translator);
        $Method->set($algorithm);

        if ($threshold === false) {
            $threshold = Configuration::ActivityView($this->translator)->elevationMinDiff();
        }

        $Calculator = new Calculation\Elevation\Calculator($this->Context->route()->elevations(), translator: $this->translator);
        $Calculator->setMethod($Method);
        $Calculator->setThreshold($threshold);
        $Calculator->calculate();

        $Data = [];
        $Points = $Calculator->strategy()
            ->smoothedData();
        $Indices = $Calculator->strategy()
            ->smoothingIndices();
        $hasDistances = $this->Context->trackdata()
            ->get(Trackdata\Entity::DISTANCE) && ! Configuration::ActivityView($this->translator)->usesTimeAsXAxis();
        $Distances = $this->Context->trackdata()
            ->get(Trackdata\Entity::DISTANCE);
        $Times = $this->Context->trackdata()
            ->get(Trackdata\Entity::TIME);
        $num = $this->Context->trackdata()
            ->num();

        foreach ($Indices as $i => $index) {
            if ($index >= $num) {
                $index = $num - 1;
            }

            if ($hasDistances) {
                $Data[(string) $Distances[$index]] = $Points[$i];
            } else {
                $Data[$Times[$index] . '000'] = $Points[$i];
            }
        }

        $this->manipulateData($Data);

        return $Data;
    }

    /**
     * Manipulate data for correct unit
     * @param array<string, mixed> $data
     */
    protected function manipulateData(array &$data)
    {
        $UnitSystem = Configuration::General($this->translator)->distanceUnitSystem();

        if ($UnitSystem->isImperial()) {
            $data = array_map(fn ($value): float => round($value * DistanceUnitSystem::FEET_MULTIPLIER / 1000), $data);
        }

        $this->updateLimits([min($data), max($data)]);
    }

    /**
     * @param array<int, mixed> $minmax array($min, $max)
     */
    protected function updateLimits(array $minmax)
    {
        $min = $minmax[0];
        $max = $minmax[1];

        if ($this->Min === false || $min < $this->Min) {
            $this->Min = $min;
        }

        if ($this->Max === false || $max > $this->Max) {
            $this->Max = $max;
        }
    }

    /**
     * Set maximal limits for all series
     */
    protected function setAxisLimits()
    {
        if ($this->Min !== false && $this->Max !== false) {
            if ($this->Max - $this->Min <= 50) {
                $minLimit = $this->Min - 20;
                $maxLimit = $this->Max + 20;
            } else {
                $minLimit = $this->Min;
                $maxLimit = $this->Max;
            }

            $this->Plot->setYLimits(1, $minLimit, $maxLimit, true);
        }
    }
}
