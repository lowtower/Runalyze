<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Section;

use App\Component\Activity\ActivityLinker;
use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\TrainingView\Table\TableLaps;
use App\Component\Chart\Activity\LapChartFactory;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Row: Laps (manual)
 *
 * @author Hannes Christiansen
 */
class SectionLapsRowManual extends TrainingViewSectionRow
{
    public function __construct(
        ActivityPresentationContext $Context,
        private readonly TranslatorInterface $translator
    ) {
        parent::__construct($Context);
    }

    protected function setPlot(): void
    {
        $this->Plot = new LapChartFactory($this->translator)->createManual(
            $this->Context,
            $this->Context->viewSettings()->distanceUnitSystem(),
            $this->Context->activityPlotSettings()->startSplitsAtZero()
        );
    }

    protected function setContent(): void
    {
        $this->hasLongTable = true;
        $this->addInfoLink();
        $this->addTable();
    }

    /**
     * Add: table
     */
    protected function addTable(): void
    {
        $Table = new TableLaps($this->Context, $this->translator);
        $this->TableData = $Table->templateData();
    }

    protected function addInfoLink(): void
    {
        // #TSC for implementing Strength-training, why not allow the show more lap-details like HR
        if (! $this->Context->isShared()) {
            $this->HeaderMessages[] = RowMessage::info(
                $this->translator->trans('More details about your laps'),
                new ActivityLinker($this->Context->activity())->urlToRoundsInfo(),
                'big'
            );
        }
    }
}
