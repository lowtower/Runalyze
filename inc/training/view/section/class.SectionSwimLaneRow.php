<?php

/**
 * This file contains class::SectionSwimLaneRow
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity;
use Runalyze\View\Activity\Context;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Row: Swim lanes
 *
 * @author Hannes Christiansen & Michael Pohl
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionSwimLaneRow extends TrainingViewSectionRowTabbedPlot
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?Context $Context = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($Context);
    }

    /**
     * Set content right
     */
    protected function setRightContent()
    {
        $Plot = new Activity\Plot\Stroke($this->Context, $this->translator);
        $this->addRightContent('stroke', $this->translator->trans('Stroke'), $Plot);
        $Plot = new Activity\Plot\Swolf($this->Context, $this->translator);
        $this->addRightContent('swolf', $this->translator->trans('SWOLF'), $Plot);
        $Plot = new Activity\Plot\Swolfcycles($this->Context, $this->translator);
        $this->addRightContent('swolfcycles', $this->translator->trans('SWOLFcycles'), $Plot);

        // #TSC only show tab, if pool-lengh is a "part" of 100 meter
        $poollength = $this->Context->swimdata()
            ->poollength(); // in cm
        if (! empty($poollength) && 100 % ($poollength / 100) === 0) {
            $Table = new TableSwimLaneAggregateInterval($this->Context, $this->translator);
            $this->addRightContent('lanes_aggregate', $this->translator->trans('Lanes') . ' 100m', $Table->templateData());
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
        $Table = new TableSwimLane($this->Context, $this->translator);
        $this->TableData = $Table->templateData();
    }
}
