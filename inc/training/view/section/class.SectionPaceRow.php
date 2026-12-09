<?php

/**
 * This file contains class::SectionPaceRow
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\PaceChartFactory;
use Runalyze\Configuration;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceInDecimalFormatUnit;
use Runalyze\View\Activity;

/**
 * Row: Heartrate
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionPaceRow extends TrainingViewSectionRowTabbedPlot
{
    /**
     * Set plot
     */
    protected function setRightContent()
    {
        if ($this->Context->trackdata()->has(\Runalyze\Model\Trackdata\Entity::PACE)) {
            $configuration = Configuration::ActivityView();
            $minimum = $configuration->paceYaxisMinimum();
            $maximum = $configuration->paceYaxisMaximum();
            $this->addRightContent('plot', __('Pace plot'), new PaceChartFactory()->create(
                $this->Context,
                Configuration::General()->distanceUnitSystem(),
                $configuration->smoothCurves(),
                $configuration->paceAxisType()->valueAsString(),
                $configuration->ignorePaceOutliers(),
                $minimum->automatic() ? null : (int) $minimum->value(),
                $maximum->automatic() ? null : (int) $maximum->value()
            ));
        }

        if (
            $this->Context->trackdata()
                ->has(\Runalyze\Model\Trackdata\Entity::PACE)
            && $this->Context->trackdata()
                ->has(\Runalyze\Model\Trackdata\Entity::TIME)
        ) {
            $Table = new TableZonesPace($this->Context);
            $tableData = $Table->templateData();

            if ($tableData === null) {
                $tableData = HTML::info(__("You'll be soon able to configure your own zones."));
            } else {
                $tableData['footer_hint'] .= HTML::info(__("You'll be soon able to configure your own zones."));
            }

            $this->addRightContent('zones', __('Pace zones'), $tableData);
        }
    }

    protected function setContent()
    {
        $this->addAveragePace();
        $this->addCalculations();

        foreach ($this->BoxedValues as &$Value) {
            $Value->defineAsFloatingBlock('w50');
        }

        if ($this->Context->dataview()->vo2max()->value() > 0) {
            $this->addInfoLink();
        }
    }

    /**
     * Add: average pace
     */
    protected function addAveragePace()
    {
        if ($this->Context->activity()->distance() > 0 && $this->Context->activity()->duration() > 0) {
            $this->BoxedValues[] = new Activity\Box\Pace($this->Context);

            if ($this->Context->sport()->getSpeedUnit() instanceof AbstractPaceInDecimalFormatUnit) {
                $this->BoxedValues[] = new Activity\Box\PaceAlternative($this->Context);
            } else {
                $this->BoxedValues[] = new Activity\Box\Speed($this->Context);
            }

            if (Activity\Box\GradeAdjustedPace::hasPace($this->Context)) {
                $this->BoxedValues[] = new Activity\Box\GradeAdjustedPace($this->Context);
            }
        }
    }

    /**
     * Add: vo2max
     */
    protected function addCalculations()
    {
        if ($this->Context->dataview()->vo2max()->value() > 0) {
            $this->BoxedValues[] = new BoxedValue(Helper::Unknown($this->Context->dataview()->vo2max()->value(), '-'), '', __('Effective VO<sub>2</sub>max'), $this->Context->dataview()->effectiveVO2maxIcon());
        }
    }

    protected function addInfoLink()
    {
        if ($this->Context->dataview()->vo2max()->value() > 0) {
            if (! $this->Context->isShared()) {
                $Linker = new Activity\Linker($this->Context->activity());
                $InfoLink = '<a data-size="small" class="window" href="' . $Linker->urlToVO2maxinfo() . '">' . __('More about VO<sub>2</sub>max estimation') . '</a>';

                $this->Footer = HTML::info($InfoLink);
            }
        }
    }
}
