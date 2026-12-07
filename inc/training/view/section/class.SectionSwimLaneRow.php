<?php

/**
 * This file contains class::SectionSwimLaneRow
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\TrackMetricChartFactory;
use Runalyze\Configuration;
use Runalyze\Model\Swimdata\Entity as Swimdata;

/**
 * Row: Swim lanes
 *
 * @author Hannes Christiansen & Michael Pohl
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionSwimLaneRow extends TrainingViewSectionRowTabbedPlot
{
    protected function setRightContent(): void
    {
        $factory = new TrackMetricChartFactory();
        $distanceUnit = Configuration::General()->distanceUnitSystem();
        $this->addRightContent('stroke', __('Stroke'), $factory->createSwimming($this->Context, Swimdata::STROKE, $distanceUnit));
        $this->addRightContent('swolf', __('SWOLF'), $factory->createSwimming($this->Context, Swimdata::SWOLF, $distanceUnit));
        $this->addRightContent('swolfcycles', __('SWOLFcycles'), $factory->createSwimming($this->Context, Swimdata::SWOLFCYCLES, $distanceUnit));

        // #TSC only show tab, if pool-lengh is a "part" of 100 meter
        $poollength = $this->Context->swimdata()
            ->poollength(); // in cm
        if (! empty($poollength) && 100 % ($poollength / 100) === 0) {
            $Table = new TableSwimLaneAggregateInterval($this->Context);
            $this->addRightContent('lanes_aggregate', __('Lanes') . ' 100m', $Table->templateData());
        }
    }

    protected function setContent()
    {
        $this->withShadow = true;
        $this->addTable();
    }

    /**
     * Add: table
     */
    protected function addTable()
    {
        $Table = new TableSwimLane($this->Context);
        $this->TableData = $Table->templateData();
    }
}
