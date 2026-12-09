<?php

/**
 * This file contains class::SectionLapsRowComputed
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\LapChartFactory;
use Runalyze\Configuration;
use Runalyze\View\Activity\Linker;

/**
 * Row: Laps (computed)
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionLapsRowComputed extends TrainingViewSectionRow
{
    protected function setPlot(): void
    {
        $this->Plot = new LapChartFactory()->createComputed(
            $this->Context,
            Configuration::General()->distanceUnitSystem(),
            Configuration::ActivityView()->startSplitsAtZero()
        );
    }

    protected function setContent()
    {
        $this->withShadow = true;
        $this->addInfoLink();
        $this->addTable();
    }

    /**
     * Add: table
     */
    protected function addTable()
    {
        $Table = new TableLapsComputed($this->Context);
        $this->TableData = $Table->templateData();
    }

    protected function addInfoLink()
    {
        if (! $this->Context->isShared()) {
            $Linker = new Linker($this->Context->activity());
            $InfoLink = '<a data-size="big" class="window" href="' . $Linker->urlToRoundsInfo() . '">' . __('More details about your laps') . '</a>';

            $this->Header = HTML::info($InfoLink);
        }
    }
}
