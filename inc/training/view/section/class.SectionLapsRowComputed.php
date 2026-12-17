<?php

declare(strict_types=1);

/**
 * This file contains class::SectionLapsRowComputed
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityLinker;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Table\TableLapsComputed;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\LapChartFactory;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Row: Laps (computed)
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionLapsRowComputed extends TrainingViewSectionRow
{
    public function __construct(
        ActivityPresentationContext $Context,
        protected readonly TranslatorInterface $translator
    ) {
        parent::__construct($Context);
    }

    protected function setPlot(): void
    {
        $this->Plot = new LapChartFactory($this->translator)->createComputed(
            $this->Context,
            $this->Context->viewSettings()->distanceUnitSystem(),
            $this->Context->activityPlotSettings()->startSplitsAtZero()
        );
    }

    protected function setContent(): void
    {
        $this->withShadow = true;
        $this->addInfoLink();
        $this->addTable();
    }

    /**
     * Add: table
     */
    protected function addTable(): void
    {
        $Table = new TableLapsComputed($this->Context, $this->translator);
        $this->TableData = $Table->templateData();
    }

    protected function addInfoLink(): void
    {
        if (! $this->Context->isShared()) {
            $Linker = new ActivityLinker($this->Context->activity(), $this->translator);
            $InfoLink = '<a data-size="big" class="window" href="' . $Linker->urlToRoundsInfo() . '">' . $this->translator->trans('More details about your laps') . '</a>';

            $this->Header = HTML::info($InfoLink);
        }
    }
}
