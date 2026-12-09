<?php

/**
 * This file contains class::SectionLapsRowManual
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\LapChartFactory;
use Runalyze\Configuration;
use Runalyze\View\Activity\Linker;

/**
 * Row: Laps (manual)
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionLapsRowManual extends TrainingViewSectionRow
{
    protected function setPlot(): void
    {
        $this->Plot = new LapChartFactory()->createManual(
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
        $Table = new TableLaps($this->Context);
        $this->TableData = $Table->templateData();
    }

    protected function addInfoLink()
    {
        // #TSC for implementing Strength-training, why not allow the show more lap-details like HR
        if (! $this->Context->isShared()) {
            $Linker = new Linker($this->Context->activity());
            $InfoLink = '<a data-size="big" class="window" href="' . $Linker->urlToRoundsInfo() . '">' . __('More details about your laps') . '</a>';

            $this->Header = HTML::info($InfoLink);
        }
    }
}
