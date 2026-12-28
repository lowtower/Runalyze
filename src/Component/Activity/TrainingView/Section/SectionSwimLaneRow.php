<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Section;

use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\Data\SwimSeries;
use App\Component\Activity\TrainingView\Table\TableSwimLane;
use App\Component\Activity\TrainingView\Table\TableSwimLaneAggregateInterval;
use App\Component\Chart\Activity\TrackMetricChartFactory;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Row: Swim lanes
 *
 * @author Hannes Christiansen & Michael Pohl
 */
class SectionSwimLaneRow extends TrainingViewSectionRowTabbedPlot
{
    public function __construct(
        ActivityPresentationContext $Context,
        private readonly TranslatorInterface $translator
    ) {
        parent::__construct($Context);
    }

    protected function setRightContent(): void
    {
        $factory = new TrackMetricChartFactory($this->translator);
        $distanceUnit = $this->Context->viewSettings()->distanceUnitSystem();
        $this->addRightContent('stroke', $this->translator->trans('Stroke'), $factory->createSwimming($this->Context, SwimSeries::STROKE, $distanceUnit));
        $this->addRightContent('swolf', $this->translator->trans('SWOLF'), $factory->createSwimming($this->Context, SwimSeries::SWOLF, $distanceUnit));
        $this->addRightContent('swolfcycles', $this->translator->trans('SWOLFcycles'), $factory->createSwimming($this->Context, SwimSeries::SWOLFCYCLES, $distanceUnit));

        // #TSC only show tab, if pool-lengh is a "part" of 100 meter
        $poollength = $this->Context->swimdata()
            ->poollength(); // in cm
        if ($poollength >= 100 && 100 % intdiv($poollength, 100) === 0) {
            $Table = new TableSwimLaneAggregateInterval($this->Context, $this->translator);
            $this->addRightContent('lanes_aggregate', $this->translator->trans('Lanes') . ' 100m', $Table->templateData());
        }
    }

    protected function setContent(): void
    {
        $this->hasLongTable = true;
        $this->addTable();
    }

    /**
     * Add: table
     */
    protected function addTable(): void
    {
        $Table = new TableSwimLane($this->Context, $this->translator);
        $this->TableData = $Table->templateData();
    }
}
