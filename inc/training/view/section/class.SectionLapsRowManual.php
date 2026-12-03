<?php

/**
 * This file contains class::SectionLapsRowManual
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\View\Activity;
use Runalyze\View\Activity\Linker;

/**
 * Row: Laps (manual)
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionLapsRowManual extends TrainingViewSectionRow
{
    protected function setPlot()
    {
        $this->Plot = new Activity\Plot\LapsManual($this->Context);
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
            $InfoLink = Ajax::window('<a href="' . $Linker->urlToRoundsInfo() . '">' . __('More details about your laps') . '</a>', 'big');

            $this->Header = HTML::info($InfoLink);
        }
    }
}
