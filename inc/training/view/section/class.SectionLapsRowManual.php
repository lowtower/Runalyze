<?php

/**
 * This file contains class::SectionLapsRowManual
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity;
use Runalyze\View\Activity\Context;
use Runalyze\View\Activity\Linker;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Row: Laps (manual)
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionLapsRowManual extends TrainingViewSectionRow
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?Context $Context = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($Context, $translator);
    }

    protected function setPlot()
    {
        $this->Plot = new Activity\Plot\LapsManual($this->Context, $this->translator);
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
        $Table = new TableLaps($this->Context, $this->translator);
        $this->TableData = $Table->templateData();
    }

    protected function addInfoLink()
    {
        // #TSC for implementing Strength-training, why not allow the show more lap-details like HR
        if (! $this->Context->isShared()) {
            $Linker = new Linker($this->Context->activity(), $this->translator);
            $InfoLink = Ajax::window('<a href="' . $Linker->urlToRoundsInfo() . '">' . $this->translator->trans('More details about your laps') . '</a>', 'big');

            $this->Header = HTML::info($InfoLink);
        }
    }
}
