<?php

/**
 * This file contains class::ActivitySeries
 * @package Runalyze\View\Activity\Plot\Series
 */

namespace Runalyze\View\Activity\Plot\Series;

use Plot;
use Runalyze\Configuration;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Activity series
 *
 * @author Hannes Christiansen
 * @package Runalyze\View\Activity\Plot\Series
 */
abstract class ActivitySeries extends \Runalyze\View\Plot\Series
{
    /**
     * @var int enum
     */
    protected $XAxis = 0;

    protected readonly TranslatorInterface $translator;

    public function __construct(
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
    }

    /**
     * @param string $key
     * @param bool $fillGaps try to fill gaps (zero values)
     */
    protected function initData(Trackdata $trackdata, $key, $fillGaps = false)
    {
        if (! $trackdata->has($key)) {
            $this->Data = [];
            return;
        }

        if ($fillGaps) {
            $this->fillGaps($trackdata, $key);
        }

        $Collector = new DataCollector($trackdata, $key, $this->translator);

        $this->Data = $Collector->data();
        $this->XAxis = $Collector->xAxis();
    }

    /**
     * Init data
     */
    protected function fillGaps(Trackdata $trackdata, string $key)
    {
        $data = $trackdata->get($key);
        $last = $data[0];

        foreach ($data as &$val) {
            if ($val == 0) {
                $val = $last;
            }

            $last = $val;
        }

        $trackdata->set($key, $data);
    }

    /**
     * Add to plot
     */
    public function addTo(Plot $Plot, ?int $yAxis, bool $addAnnotations = true): void
    {
        if ($this->Data === []) {
            return;
        }

        parent::addTo($Plot, $yAxis, $addAnnotations);

        switch ($this->XAxis) {
            case DataCollector::X_AXIS_DISTANCE:
                $Plot->setXUnitFactor(
                    Configuration::General($this->translator)->distanceUnitSystem()->distanceToPreferredUnitFactor(),
                    Configuration::General($this->translator)->distanceUnitSystem()->distanceUnit()
                );

                $stepSize = Configuration::General($this->translator)->distanceUnitSystem()->distanceToKmFactor();

                if ($stepSize !== round($stepSize)) {
                    $totalDistanceInKm = array_key_last($this->Data);

                    while ($totalDistanceInKm / $stepSize > 15) {
                        $stepSize *= 2;
                    }

                    while ($totalDistanceInKm / $stepSize < 4) {
                        $stepSize /= 2;
                    }

                    $Plot->Options['xaxis']['tickSize'] = $stepSize;
                }

                break;

            case DataCollector::X_AXIS_TIME:
                $Plot->setXAxisAsTime();
                $Plot->setXAxisTimeFormat('%h:%M:%S');
                $Plot->Options['xaxis']['ticks'] = 5;
                break;

            case DataCollector::X_AXIS_INDEX:
                $Plot->hideXLabels();
        }
    }
}
