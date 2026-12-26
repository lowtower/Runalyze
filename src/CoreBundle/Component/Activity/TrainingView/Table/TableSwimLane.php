<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Table;

use Runalyze\Bundle\CoreBundle\Component\Activity\Data\SwimSeriesLoop;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeriesLoop;
use Runalyze\Bundle\CoreBundle\Component\Activity\Round\RoundCollection;
use Runalyze\Bundle\CoreBundle\Component\Activity\StrokeType;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Distance;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Duration;

/**
 * Display swim lanes
 *
 * @author Hannes Christiansen & Michael Pohl
 */
class TableSwimLane extends TableLapsAbstract
{
    /**
     * Data for the twig template `activity/training_view/table.html.twig`
     *
     * @return array<string, mixed>
     */
    public function templateData(): array
    {
        $header = [
            $this->cell(''),
            $this->cell($this->translator->trans('Distance')),
            $this->cell($this->translator->trans('Time')),
            $this->cell($this->translator->trans('Swolf')),
            $this->cell($this->translator->trans('Strokes')),
            $this->cell($this->translator->trans('Type')),
        ];

        $rows = [];

        $Loop = new SwimSeriesLoop($this->Context->swimdata());
        $Poollength = $this->Context->swimdata()
            ->poollength() / 100000;
        $TrackLoop = new TrackSeriesLoop($this->Context->trackdata());
        $strokeType = StrokeType::Freestyle;
        $Distance = new Distance($this->translator, 0, $this->Context->viewSettings()->distanceUnitSystem());

        $pauseTrackloopIdx = $this->getTrackloopPauseIdx($this->Context->activity()->splits(), $TrackLoop);

        $max = $Loop->num();
        $hasBreak = false;
        $interval = 1;
        $intervalLanes = 0;
        $swolfs = 0;
        $strokes = 0;

        for ($i = 1, $lane = 0; $i <= $max; ++$i) {
            $strokeType = StrokeType::tryFrom($Loop->stroketype()) ?? StrokeType::Freestyle;
            $Distance->set($TrackLoop->distance());

            $lapFinished = in_array($TrackLoop->index(), $pauseTrackloopIdx);

            // #TSC: add more info to lanes-table: pause-lanes, summary line
            if ($lapFinished && $strokeType === StrokeType::Break) {
                if ($swolfs > 0 || $strokes > 0) {
                    // show the summary lane of this interval
                    $rows[] = $this->summaryRow($Poollength, $interval, $intervalLanes, $swolfs, $strokes);
                }

                $interval++;

                $intervalLanes = 0;
                $swolfs = 0;
                $strokes = 0;

                // TSC: pause/rest handling: if pause, show the pause lane
                $rows[] = [
                    'class' => 'r unimportant',
                    'style' => '',
                    'cells' => [
                        $this->cell(''),
                        $this->cell(''),
                        $this->cell(Duration::format($TrackLoop->difference(TrackSeries::TIME))),
                        $this->cell(''),
                        $this->cell(''),
                        $this->cell($strokeType->shortName($this->translator)),
                    ],
                ];

                $hasBreak = true;
            } else {
                $cells = [];

                if ($strokeType !== StrokeType::Break) {
                    $lane++;
                    $intervalLanes++;

                    $cells[] = $this->cell($lane . '.');
                    $cells[] = $this->cell($Distance->stringMeter());
                    $cells[] = $this->cell(Duration::format($TrackLoop->difference(TrackSeries::TIME)));
                    $cells[] = $this->cell((string) $Loop->swolf());
                    $cells[] = $this->cell((string) $Loop->stroke());
                } else {
                    $cells[] = $this->cell('');
                    $cells[] = $this->cell('');
                    $cells[] = $this->cell(Duration::format($TrackLoop->difference(TrackSeries::TIME)));
                    $cells[] = $this->cell('');
                    $cells[] = $this->cell('');
                }

                $swolfs += empty($Loop->swolf()) ? 0 : $Loop->swolf();
                $strokes += empty($Loop->stroke()) ? 0 : $Loop->stroke();

                $cells[] = $this->cell($strokeType->shortName($this->translator));

                $rows[] = [
                    'class' => 'r',
                    'style' => '',
                    'cells' => $cells,
                ];
            }

            $TrackLoop->nextStep();
            $Loop->nextStep();
        }

        // #TSC: in break/rest add the last interval "summary"; but only if the last is not a break interval
        if ($hasBreak && $strokeType !== StrokeType::Break) {
            $rows[] = $this->summaryRow($Poollength, $interval, $intervalLanes, $swolfs, $strokes);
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

    // create a array with trackloop-indexes where the pause laps/rounds including #TSC
    /**
     * @return list<int>
     */
    protected function getTrackloopPauseIdx(RoundCollection $splits, TrackSeriesLoop $trackLoop): array
    {
        $result = [];

        if (! $this->Context->trackdata()->has(TrackSeries::TIME)) {
            return $result;
        }

        $time = 0;
        foreach ($splits as $Split) {
            $time += $Split->getDuration();
            if (! $Split->isActive()) {
                $trackLoop->moveToTime((int) $time);
                $result[] = $trackLoop->index();
            }
        }

        // reset further use
        $trackLoop->reset();

        return $result;
    }

    /**
     * Summary row with infos about the previous lanes.
     * #TSC
     *
     * @return array<string, mixed>
     */
    protected function summaryRow(float $Poollength, int $interval, int $intervalLanes, int|float $swolfs, int|float $strokes): array
    {
        $distance = new Distance($this->translator, $Poollength * $intervalLanes, $this->Context->viewSettings()->distanceUnitSystem());

        return [
            'class' => 'r unimportant',
            'style' => '',
            'cells' => [
                $this->cell($interval . './' . $intervalLanes),
                $this->cell($distance->stringMeter()),
                $this->cell(''),
                $this->cell('&#216; ' . ($intervalLanes !== 0 ? round($swolfs / $intervalLanes) : '-')),
                $this->cell('&#216; ' . ($intervalLanes !== 0 ? round($strokes / $intervalLanes) : '-')),
                $this->cell('Summary'),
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
