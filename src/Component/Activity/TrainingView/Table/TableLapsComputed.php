<?php

namespace App\Component\Activity\TrainingView\Table;

use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\Data\TrackSeries;
use App\Component\Activity\Laps\Lap;
use App\Component\Activity\Laps\Laps;
use App\Component\Activity\PaceFormatter;
use App\Component\Activity\Value\Distance;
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
        $showCellForHeartrate = $this->Context->trackdata()
            ->has(TrackSeries::HEARTRATE);
        $showCellForElevation = $this->Context->hasRoute() && $this->Context->route()
            ->hasElevations();

        $distanceUnit = $this->Context->viewSettings()->distanceUnitSystem();
        $paceFormatter = new PaceFormatter($this->Context->sport()->paceUnit);

        $header = [
            $this->cell($this->translator->trans('Distance')),
            $this->cell($this->translator->trans('Time')),
            $this->cell($this->translator->trans('Pace'), $paceFormatter->appendix()),
        ];

        if ($showCellForHeartrate) {
            $header[] = $this->cell($this->translator->trans('avg.') . ' ' . $this->translator->trans('bpm'));
        }

        if ($showCellForElevation) {
            $header[] = $this->cell($this->translator->trans('elev.'));
        }

        $header[] = [
            'content' => '',
            'range' => [$this->translator->trans('slower'), $this->translator->trans('faster')],
        ];

        $rows = [];
        $laps = array_values($this->Laps->objects());
        $deviations = PaceDeviations::percentages(
            array_map(static fn (Lap $lap): ?int => $lap->paceInSecondsPerKilometer(), $laps),
            PaceFormatter::secondsPerKilometer($this->Context->trackdata()->totalTime(), $this->Context->trackdata()->totalDistance())
        );

        foreach ($laps as $index => $Lap) {
            $pace = $Lap->paceInSecondsPerKilometer();

            $cells = [
                $this->cell($Lap->trackDistance()->string(true, Distance::DEFAULT_DECIMALS_SPLIT_TABLE)),
                $this->cell($Lap->trackDuration()->string()),
                $pace === null ? $this->cell('') : $this->cell($paceFormatter->value($pace)),
            ];

            if ($showCellForHeartrate) {
                $cells[] = $this->cell((string) $Lap->HRavg()->inBPM());
            }

            if ($showCellForElevation) {
                $cells[] = [
                    'content' => '+' . Elevation::format($Lap->elevationUp(), false, $distanceUnit) . '/-' . Elevation::format($Lap->elevationDown(), false, $distanceUnit),
                ];
            }

            $cells[] = [
                'deviation' => $deviations[$index],
            ];

            $rows[] = [
                'cells' => $cells,
            ];
        }

        return [
            'header' => $header,
            'bodies' => [
                [
                    'rows' => $rows,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function cell(string $content, string $unit = ''): array
    {
        return [
            'content' => $content,
            'unit' => $unit,
        ];
    }
}
