<?php

/**
 * This file contains class::SectionLapsRowComputed
 * @package Runalyze\DataObjects\Training\View\Section
 */

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\LapChartFactory;
use Runalyze\Configuration;
use Runalyze\Translation\TranslatorRegistry;
use Runalyze\View\Activity\Linker;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Row: Laps (computed)
 *
 * @author Hannes Christiansen
 * @package Runalyze\DataObjects\Training\View\Section
 */
class SectionLapsRowComputed extends TrainingViewSectionRow
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?ActivityPresentationContext $Context = null,
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
        parent::__construct($Context, $translator);
    }

    protected function setPlot(): void
    {
        $this->Plot = new LapChartFactory($this->translator)->createComputed(
            $this->Context,
            $this->Context->configuration()?->getGeneral()->getDistanceUnitSystem() ?? Configuration::General($this->translator)->distanceUnitSystem(),
            $this->Context->configuration()?->getActivityView()->startSplitsAtZero() ?? Configuration::ActivityView($this->translator)->startSplitsAtZero()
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
        $Table = new TableLapsComputed($this->Context, $this->translator);
        $this->TableData = $Table->templateData();
    }

    protected function addInfoLink()
    {
        if (! $this->Context->isShared()) {
            $Linker = new Linker($this->Context->activity(), $this->translator);
            $InfoLink = '<a data-size="big" class="window" href="' . $Linker->urlToRoundsInfo() . '">' . $this->translator->trans('More details about your laps') . '</a>';

            $this->Header = HTML::info($InfoLink);
        }
    }
}
