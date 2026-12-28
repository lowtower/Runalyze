<?php

namespace App\Component\Activity\TrainingView\Table;

use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\PaceFormatter;
use App\Component\Activity\TrainingView\Section\RowMessage;
use App\Component\Activity\Value\Distance;
use App\Component\Activity\Value\Duration;
use App\Component\Activity\Value\SignedDifference;
use App\Component\Configuration\Parameter\DistanceUnitSystem;
use App\Component\Unit\PaceUnit;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Display PaceGoal / PacePro.
 * #TSC
 *
 * @author codeproducer
 */
class TablePaceGoal
{
    public Distance $distance;

    // Tolerance in % between stored running values and run-values from the plan; if the diff is higher than the tolerance, a warning is shown
    protected float $TolerancePercent = 3.5;

    public function __construct(
        protected ActivityPresentationContext $context,
        private readonly TranslatorInterface $translator
    ) {
        $unit = new DistanceUnitSystem($this->translator, DistanceUnitSystem::METRIC);

        $this->distance = new Distance($this->translator, 0, $unit);
    }

    /**
     * Data for the twig template `activity/training_view/table.html.twig`
     *
     * @return array<string, mixed>
     */
    public function templateData(): array
    {
        $inPaceGoal = $this->context->activity()->paceGoal();
        $activityTimeS = $this->context->activity()->duration();
        $activityDistanceM = $this->context->activity()->distance() * 1000;

        $paceFormatter = new PaceFormatter(PaceUnit::SecondsPerKilometer);
        $sumPpDistM = 0;
        $sumDistM = 0;
        $sumPpTimeS = 0;
        $sumTimeS = 0;

        $rows = [];
        $count = 1;

        foreach ($inPaceGoal as $split) {
            $sumPpDistM += $split['pp_dist_m'];
            $sumDistM += $split['dist_m'];
            $sumPpTimeS += $split['pp_t_s'];
            $sumTimeS += $split['t_s'];

            $durationGoal = new Duration($split['pp_t_s']);
            $durationRun = new Duration($split['t_s']);
            $paceGoal = PaceFormatter::secondsPerKilometer((int) $split['pp_t_s'], (int) $split['pp_dist_m'] / 1000);
            $paceRun = PaceFormatter::secondsPerKilometer((int) $split['t_s'], (int) $split['dist_m'] / 1000);

            $rows[] = [
                'style' => '',
                'cells' => [
                    $this->cell((string) $count++),
                    $this->goalCell($this->formatDistance($split['pp_dist_m'])),
                    $this->cell($this->formatDistance($split['dist_m'])),
                    $this->cell($this->formatDistance($sumDistM)),
                    $this->goalCell($durationGoal->string()),
                    $this->cell($durationRun->string()),
                    $this->cell($durationGoal->compareTo($durationRun)),
                    $this->goalCell($paceFormatter->format($paceGoal)),
                    $this->cell($paceFormatter->format($paceRun)),
                    $this->cell($paceFormatter->compare($paceRun, $paceGoal), 'padding-right: 20px;'),
                ],
            ];
        }

        $durationGoal = new Duration($sumPpTimeS);
        $durationRun = new Duration($sumTimeS);
        $paceGoal = PaceFormatter::secondsPerKilometer((int) $sumPpTimeS, (int) $sumPpDistM / 1000);
        $paceRun = PaceFormatter::secondsPerKilometer((int) $sumTimeS, (int) $sumDistM / 1000);

        $summaryRow = [
            'style' => 'border-top: 1px solid #666;',
            'cells' => [
                $this->cell(''),
                $this->goalCell($this->formatDistance($sumPpDistM)),
                $this->cell($this->formatDistance($sumDistM)),
                $this->cell($this->formatDistance($sumDistM)),
                $this->goalCell($durationGoal->string()),
                $this->cell($durationRun->string()),
                $this->cell($durationGoal->compareTo($durationRun)),
                $this->goalCell($paceFormatter->format($paceGoal)),
                $this->cell($paceFormatter->format($paceRun)),
                $this->cell($paceFormatter->compare($paceRun, $paceGoal), 'padding-right: 20px;'),
            ],
        ];

        return [
            'class' => 'fullwidth zebra-style',
            // set height, so that the layout not change why change the tab
            'wrapper_style' => 'height: 200px; overflow: scroll;',
            'messages' => $this->messagesFor($activityTimeS, $activityDistanceM, $sumTimeS, $sumDistM),
            'header' => $this->headerTemplateData(),
            'bodies' => [
                [
                    'rows' => $rows,
                ],
                [
                    'rows' => [$summaryRow],
                ],
            ],
        ];
    }

    /**
     * Check if the current activity and the IST values from the pace-goal are "valid"
     *
     * @param int $activityTimeS [s]
     * @param float $activityDistanceM [m]
     * @return list<RowMessage> empty if the values match the goal
     */
    private function messagesFor(int $activityTimeS, float $activityDistanceM, int|float $sumTimeS, int|float $sumDistM): array
    {
        if ($sumTimeS <= 0 || $sumDistM <= 0) {
            return [RowMessage::warning($this->translator->trans('Pace-Goal values do not contain a valid recorded distance and duration.'))];
        }

        $diffTime = round(abs(100 / $sumTimeS * $activityTimeS - 100), 1);
        $diffDist = round(abs(100 / $sumDistM * $activityDistanceM - 100), 1);

        if ($diffTime >= $this->TolerancePercent || $diffDist >= $this->TolerancePercent) {
            return [RowMessage::warning($this->translator->trans(
                'Your activity distance (%distance%, %distanceDifference%%) and/or duration (%duration%, %durationDifference%%) differ more than %tolerance%% from your goal values. Maybe you have changed your activity data after the import and the Pace-Goal values are out-dated.',
                [
                    '%distance%' => $this->formatDistance((int) $activityDistanceM),
                    '%distanceDifference%' => $diffDist,
                    '%duration%' => Duration::format($activityTimeS),
                    '%durationDifference%' => $diffTime,
                    '%tolerance%' => $this->TolerancePercent,
                ]
            ))];
        }

        return [];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function headerTemplateData(): array
    {
        return [
            $this->cell('#'),
            $this->goalCell($this->translator->trans('Distance') . ' ' . $this->translator->trans('Goal')),
            $this->cell($this->translator->trans('Distance')),
            $this->cell($this->translator->trans('Distance') . ' ∑'),
            $this->goalCell($this->translator->trans('Time') . ' ' . $this->translator->trans('Goal')),
            $this->cell($this->translator->trans('Time')),
            $this->differenceHeaderCell($this->translator->trans('Time')),
            $this->goalCell($this->translator->trans('Pace') . ' ' . $this->translator->trans('Goal')),
            $this->cell($this->translator->trans('Pace')),
            $this->differenceHeaderCell($this->translator->trans('Pace'), 'padding-right: 20px;'),
        ];
    }

    protected function formatDistance(int $meter): string
    {
        $this->distance->set($meter / 1000);
        return $this->distance->stringMeter();
    }

    /**
     * @return array<string, mixed>
     */
    private function cell(string|SignedDifference|null $content, string $style = ''): array
    {
        return [
            'content' => $content,
            'style' => $style,
            'colspan' => 0,
            'italic' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function differenceHeaderCell(string $label, string $style = ''): array
    {
        return [
            ...$this->cell($label . ' Δ', $style),
            'hint' => $this->translator->trans('Plus/green means you are faster/better than<br/>your goal. Minus/red you are slower/worse.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function goalCell(string $content, string $style = ''): array
    {
        return [
            'content' => $content,
            'style' => $style,
            'colspan' => 0,
            'italic' => true,
        ];
    }
}
