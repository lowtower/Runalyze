<?php

/**
 * This file contains class::SectionHRVRow
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollector;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\HrvChartFactory;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\PoincareChartFactory;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TrackChartData;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TrackMetricChartFactory;
use Runalyze\Calculation\HRV\Calculator;
use Runalyze\Configuration;
use Runalyze\Model\HRV;
use Runalyze\Model\Trackdata;
use Runalyze\View\Activity\Box;

/**
 * Row: HRV
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionHRVRow extends TrainingViewSectionRowTabbedPlot
{
    protected function setContent()
    {
        $this->addBoxesForHRVstatistics();
    }

    /**
     * Set content right
     */
    protected function setRightContent()
    {
        if ($this->Context->hrv()->has(HRV\Entity::DATA)) {
            [$intervals, $differences] = new HrvChartFactory()->create(
                $this->Context->activity()->id(),
                $this->Context->hrv(),
                $this->Context->trackdata()->time()
            );
            $this->addRightContent('hrv', __('R-R intervals'), $intervals);
            $this->addRightContent('hrv-sd', __('Successive differences'), $differences);
            $this->addRightContent('hrvpoincare', __('Poincaré plot'), new PoincareChartFactory()->create($this->Context->activity()->id(), $this->Context->hrv()));
        }

        // #TSC show respiration-rate, if available; it's not part of the HVR table, but on Fenix its only
        // available/tracked if the HRM sensor run is used
        if ($this->Context->hasTrackdata() && $this->Context->trackdata()->has(Trackdata\Entity::RESPIRATION_RATE)) {
            $this->addRightContent('respirationrate', __('Atemfrequenz'), new TrackMetricChartFactory()->createRespirationRate(
                $this->Context->activity()->id(),
                new DataCollector($this->Context->trackdata(), Trackdata\Entity::RESPIRATION_RATE),
                Configuration::General()->distanceUnitSystem(),
                Configuration::ActivityView()->smoothCurves(),
                new TrackChartData()->routeDistance($this->Context)
            ));
        }
    }

    /**
     * Add cadence and power
     */
    protected function addBoxesForHRVstatistics()
    {
        $Calculator = new Calculator($this->Context->hrv());
        $Calculator->calculate();

        $boxes = [
            new BoxedValue(number_format(log($Calculator->RMSSD()), 1), '', 'lnRMSSD'),
            new BoxedValue((string) round($Calculator->mean()), 'ms', __('avg.') . ' ' . __('R-R interval')),
            new BoxedValue((string) round($Calculator->RMSSD()), 'ms', 'RMSSD'),
            new BoxedValue((string) round($Calculator->SDSD()), 'ms', 'SDSD'),
            new BoxedValue((string) round($Calculator->SDNN()), 'ms', 'SDNN'),
            new BoxedValue($Calculator->SDANN() > 0 ? round($Calculator->SDANN()) : '-', 'ms', '5 min-SDANN'),
            new BoxedValue(number_format($Calculator->pNN50() * 100, 1), '%', 'pNN50'),
            new BoxedValue(number_format($Calculator->pNN20() * 100, 1), '%', 'pNN20'),
            new BoxedValue(number_format($Calculator->percentageAnomalies() * 100, 1), '%', __('Anomalies')),
        ];

        // #TSC add respiration rate if available (its not direct a HRV value)
        if ($this->Context->activity()->avgRespirationRate() > 0) {
            $boxes[] = new Box\RespirationRate($this->Context);
        }

        foreach ($boxes as $box) {
            $box->defineAsFloatingBlock('w50');
            $this->BoxedValues[] = $box;
        }
    }
}
