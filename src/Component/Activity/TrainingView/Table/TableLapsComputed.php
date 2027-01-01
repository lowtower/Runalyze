<?php

namespace App\Component\Activity\TrainingView\Table;

use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\Data\TrackSeries;
use App\Component\Activity\Laps\Lap;
use App\Component\Activity\Laps\Laps;
use App\Component\Activity\Round\Round;
use App\Component\Activity\Round\RoundCollection;
use App\Component\Activity\Value\Elevation;
use Symfony\Contracts\Translation\TranslatorInterface;
use ValueError;

/**
 * Table: computed laps
 *
 * @author Hannes Christiansen
 */
class TableLapsComputed extends TableLapsAbstract
{
    private readonly Laps $Laps;

    public function __construct(
        ActivityPresentationContext $Context,
        TranslatorInterface $translator
    ) {
        parent::__construct($Context, $translator);
        $this->Laps = $this->createLaps();
    }

    private function createLaps(): Laps
    {
        $singleDistance = $this->Context->viewSettings()->distanceUnitSystem()->distanceToKmFactor();
        $totalDistance = $this->Context->trackdata()
            ->totalDistance();

        if ($totalDistance < 2 * $singleDistance) {
            $Distances = [$singleDistance];
        } else {
            try {
                $Distances = range($singleDistance, $totalDistance, $singleDistance);
            } catch (ValueError) {
                $Distances = [$singleDistance];
            }
        }

        $laps = new Laps($this->translator, $this->Context->viewSettings());
        $laps->calculateFrom($Distances, $this->Context->trackdata(), $this->Context->hasRoute() ? $this->Context->route() : null);

        return $laps;
    }

    /**
     * Data for the twig template `activity/training_view/table.html.twig`
     *
     * @return array<string, mixed>
     */
    public function templateData(): array
    {
        $laps = array_values($this->Laps->objects());
        $distanceUnit = $this->Context->viewSettings()
            ->distanceUnitSystem();

        $table = new SplitTable(
            new RoundCollection(array_map(
                static fn (Lap $lap): Round => new Round($lap->distance()->kilometer(), $lap->duration()->seconds()),
                $laps
            )),
            $this->Context->sport()
                ->paceUnit,
            $this->translator,
            $distanceUnit
        );

        if ($this->Context->trackdata()->has(TrackSeries::HEARTRATE)) {
            $table->addColumn(
                $this->translator->trans('avg.') . ' ' . $this->translator->trans('bpm'),
                $this->translator->trans('avg.') . ' ' . $this->translator->trans('Heart rate'),
                array_map(static fn (Lap $lap): string => (string) $lap->HRavg()->inBPM(), $laps)
            );
        }

        if ($this->Context->hasRoute() && $this->Context->route()->hasElevations()) {
            $table->addColumn(
                $this->translator->trans('elev.'),
                $this->translator->trans('Elevation'),
                array_map(
                    static fn (Lap $lap): string => '+' . Elevation::format($lap->elevationUp(), false, $distanceUnit)
                        . '/-' . Elevation::format($lap->elevationDown(), false, $distanceUnit),
                    $laps
                )
            );
        }

        return $table->templateData();
    }
}
