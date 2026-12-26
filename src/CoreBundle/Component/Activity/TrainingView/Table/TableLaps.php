<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Table;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeriesLoop;
use Runalyze\Bundle\CoreBundle\Component\Activity\DemandedPace;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Table: laps
 *
 * @author Hannes Christiansen
 */
class TableLaps extends TableLapsAbstract
{
    private readonly SplitTable $SplitsView;

    public function __construct(
        ActivityPresentationContext $Context,
        TranslatorInterface $translator
    ) {
        parent::__construct($Context, $translator);
        $this->SplitsView = $this->createSplitTable();
    }

    /**
     * Data for the twig template `activity/training_view/table.html.twig`
     *
     * @return array<string, mixed>
     */
    public function templateData(): array
    {
        return $this->SplitsView->templateData();
    }

    private function createSplitTable(): SplitTable
    {
        $Splits = $this->Context->activity()
            ->splits();
        $SplitsView = new SplitTable($Splits, $this->Context->sport()->paceUnit, $this->translator, $this->Context->viewSettings()->distanceUnitSystem());
        $SplitsView->setDemandedPace(DemandedPace::fromTitle($this->Context->activity()->title()));

        if ($this->Context->trackdata()->has(TrackSeries::DISTANCE) && $this->Context->hasRaceResult()) {
            $SplitsView->setHalfsOfCompetition($this->computeHalfs());
        }

        return $SplitsView;
    }

    /**
     * @return list<array{s: float, km: float}>
     */
    protected function computeHalfs(): array
    {
        $Halfs = [];

        $Loop = new TrackSeriesLoop($this->Context->trackdata());
        $Loop->moveToDistance($this->Context->trackdata()->totalDistance() / 2);
        $Halfs[] = $this->halfFromLoop($Loop);

        $Loop->moveToDistance($this->Context->trackdata()->totalDistance());
        $Halfs[] = $this->halfFromLoop($Loop);

        return $Halfs;
    }

    /**
     * @return array{s: float, km: float}
     */
    protected function halfFromLoop(TrackSeriesLoop $Loop): array
    {
        return [
            's' => $Loop->difference(TrackSeries::TIME),
            'km' => $Loop->difference(TrackSeries::DISTANCE),
        ];
    }
}
