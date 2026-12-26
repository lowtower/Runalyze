<?php

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Table;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Laps\Laps;
use Runalyze\Bundle\CoreBundle\Component\Activity\PaceFormatter;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Distance;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Elevation;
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

        $header = [
            $this->cell($this->translator->trans('Distance')),
            $this->cell($this->translator->trans('Time')),
            $this->cell($this->translator->trans('Pace')),
        ];

        if ($showCellForHeartrate) {
            $header[] = $this->cell($this->translator->trans('avg.') . ' ' . $this->translator->trans('bpm'));
        }

        if ($showCellForElevation) {
            $header[] = $this->cell($this->translator->trans('elev.'));
        }

        $rows = [];
        $distanceUnit = $this->Context->viewSettings()->distanceUnitSystem();
        $paceFormatter = new PaceFormatter($this->Context->sport()->paceUnit);
        foreach ($this->Laps->objects() as $Lap) {
            $pace = $Lap->paceInSecondsPerKilometer();
            $paceValue = $pace === null ? '' : $paceFormatter->value($pace);
            $paceAppendix = $pace === null ? '' : $paceFormatter->appendix();

            $cells = [
                $this->cell($Lap->trackDistance()->string(true, Distance::DEFAULT_DECIMALS_SPLIT_TABLE)),
                $this->cell($Lap->trackDuration()->string()),
                $this->cell($paceValue . '<small>' . $paceAppendix . '</small>'),
            ];

            if ($showCellForHeartrate) {
                $cells[] = $this->cell($Lap->HRavg()->inBPM() . '<small>bpm</small>');
            }

            if ($showCellForElevation) {
                $cells[] = [
                    'class' => 'c',
                    'style' => '',
                    'content' => '+' . Elevation::format($Lap->elevationUp(), false, $distanceUnit) . '/-' . Elevation::format($Lap->elevationDown(), false, $distanceUnit),
                ];
            }

            $rows[] = [
                'class' => 'r',
                'style' => '',
                'cells' => $cells,
            ];
        }

        return [
            'class' => 'fullwidth zebra-style',
            'wrapper_style' => '',
            'warning' => '',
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
    private function cell(string $content): array
    {
        return [
            'class' => '',
            'style' => '',
            'content' => $content,
        ];
    }
}
