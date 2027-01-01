<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Table;

use App\Component\Activity\PaceFormatter;
use App\Component\Activity\Round\RoundCollection;
use App\Component\Activity\Value\Distance;
use App\Component\Activity\Value\Duration;
use App\Component\Activity\Value\SignedDifference;
use App\Component\Configuration\Parameter\DistanceUnitSystem;
use App\Component\Unit\PaceUnit;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @author Hannes Christiansen
 */
final class SplitTable
{
    /**
     * @var list<array{s: float, km: float}>
     */
    private array $Halfs = [];

    /**
     * @var list<array{content: string, title: string, values: list<string>}>
     */
    private array $additionalColumns = [];

    private readonly PaceFormatter $paceFormatter;

    private int $demandedPace = 0;

    private int $achievedPace;

    private bool $hasAchievedPace;

    private ?int $achievedPaceActive = null;

    public function __construct(
        private readonly RoundCollection $Splits,
        PaceUnit $paceUnit,
        private readonly TranslatorInterface $translator,
        private readonly DistanceUnitSystem $distanceUnit
    ) {
        $this->paceFormatter = new PaceFormatter($paceUnit);
        $this->init();
    }

    private function formatDistance(float $distance): string
    {
        return new Distance($this->translator, $distance, $this->distanceUnit)->string(true, Distance::DEFAULT_DECIMALS_SPLIT_TABLE);
    }

    private function init(): void
    {
        $totalTime = $this->Splits->getTotalDuration();
        $totalDistance = $this->Splits->getTotalDistance();
        $this->achievedPace = PaceFormatter::secondsPerKilometer($totalTime, $totalDistance);
        $this->hasAchievedPace = $totalTime > 0 && $totalDistance > 0.0;

        if ($this->Splits->hasActiveAndInactiveRounds()) {
            $timeActive = 0;
            $distanceActive = 0;

            foreach ($this->Splits as $Split) {
                if ($Split->isActive()) {
                    $timeActive += $Split->getDuration();
                    $distanceActive += $Split->getDistance();
                }
            }

            if ($timeActive > 0 && $distanceActive > 0.0) {
                $this->achievedPaceActive = PaceFormatter::secondsPerKilometer($timeActive, $distanceActive);
            }
        }
    }

    public function setDemandedPace(float $demandedPace): void
    {
        $this->demandedPace = (int) round($demandedPace);
    }

    /**
     * @param list<array{s: float, km: float}> $Halfs
     */
    public function setHalfsOfCompetition(array $Halfs): void
    {
        $this->Halfs = $Halfs;
    }

    /**
     * @param list<string> $values one for each split
     */
    public function addColumn(string $heading, string $fullHeading, array $values): void
    {
        $this->additionalColumns[] = [
            'content' => $heading,
            'title' => $fullHeading,
            'values' => $values,
        ];
    }

    /**
     * Data for the twig template `activity/training_view/table.html.twig`
     *
     * @return array<string, mixed>
     */
    public function templateData(): array
    {
        $splitRows = [];
        $hasDistance = $this->appendSplits($splitRows);
        $header = $this->headerTemplateData();

        if ($hasDistance) {
            $header[] = [
                'content' => '',
                'range' => [$this->translator->trans('slower'), $this->translator->trans('faster')],
            ];
        }

        $summaryRows = [];
        $this->appendGoalRow($summaryRows);

        if ($hasDistance) {
            $this->appendAverageRows($summaryRows);
            $this->appendHalfsRows($summaryRows);
        }

        return [
            'header' => $header,
            'bodies' => [
                [
                    'rows' => $splitRows,
                ],
                [
                    'rows' => $summaryRows,
                ],
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function headerTemplateData(): array
    {
        return [
            $this->cell(''),
            $this->cell($this->translator->trans('Distance')),
            $this->cell($this->translator->trans('Time')),
            [
                ...$this->cell($this->translator->trans('Pace')),
                'unit' => $this->paceFormatter->appendix(),
            ],
            [
                ...$this->cell($this->translator->trans('diff')),
                'title' => $this->translator->trans('Difference'),
            ],
            ...array_map(static fn (array $column): array => [
                'content' => $column['content'],
                'title' => $column['title'],
            ], $this->additionalColumns),
        ];
    }

    /**
     * Append all splits as rows, marked after a rest if only active laps are shown.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return bool whether any split comes with distance/pace
     */
    private function appendSplits(array &$rows): bool
    {
        $i = 0;
        $followsRest = false;
        $hasDistance = false;
        $paces = [];

        $showOnlyActive = $this->Splits->hasActiveAndInactiveRounds() && $this->Splits->hasActiveRounds(2);

        foreach ($this->Splits as $index => $Split) {
            if ($showOnlyActive && ! $Split->isActive()) {
                $followsRest = $i > 0;

                continue;
            }

            $pace = PaceFormatter::secondsPerKilometer($Split->getDuration(), $Split->getDistance());

            if ($Split->getDistance() > 0) {
                $hasDistance = true;
            }

            $paces[] = $pace;
            $rows[] = [
                'is_separated' => $followsRest,
                'cells' => [
                    $this->cell(++$i . '.'),
                    $this->cell($hasDistance ? $this->formatDistance($Split->getDistance()) : ''),
                    $this->cell(Duration::format($Split->getDuration())),
                    $hasDistance ? $this->cell($this->paceFormatter->value($pace)) : $this->cell(''),
                    $this->cell($hasDistance ? $this->paceDifference($pace) : ''),
                    ...array_map(fn (array $column): array => $this->cell($column['values'][$index] ?? ''), $this->additionalColumns),
                ],
            ];
            $followsRest = false;
        }

        if ($hasDistance) {
            foreach (PaceDeviations::percentages($paces, $this->referencePace()) as $index => $percentage) {
                $rows[$index]['cells'][] = [
                    'deviation' => $percentage,
                ];
            }
        }

        return $hasDistance;
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    private function appendGoalRow(array &$rows): void
    {
        if ($this->demandedPace <= 0) {
            return;
        }

        $rows[] = [
            'cells' => [
                $this->spanCell($this->translator->trans('Goal') . ': ', 3),
                $this->cell($this->paceFormatter->value($this->demandedPace)),
                $this->cell(''),
            ],
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    private function appendAverageRows(array &$rows): void
    {
        if ($this->achievedPaceActive !== null) {
            $rows[] = [
                'cells' => [
                    $this->spanCell($this->translator->trans('Average (active)') . ': ', 3),
                    $this->cell($this->paceFormatter->value($this->achievedPaceActive)),
                    $this->cell($this->paceDifference($this->achievedPaceActive, true)),
                ],
            ];
        }

        $rows[] = [
            'cells' => [
                $this->spanCell($this->translator->trans('Average (total)') . ': ', 3),
                $this->cell($this->paceFormatter->value($this->achievedPace)),
                $this->cell(''),
            ],
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    private function appendHalfsRows(array &$rows): void
    {
        if ($this->Halfs === []) {
            return;
        }

        $rows[] = [
            'is_heading' => true,
            'cells' => [$this->spanCell($this->translator->trans('1st/2nd Half'), 5)],
        ];

        $totalTime = 0;
        $totalDist = 0;

        foreach ($this->Halfs as $Half) {
            $totalTime += $Half['s'];
            $totalDist += $Half['km'];
        }

        $totalPace = PaceFormatter::secondsPerKilometer($totalTime, $totalDist);

        foreach ($this->Halfs as $Half) {
            $pace = PaceFormatter::secondsPerKilometer($Half['s'], $Half['km']);

            $rows[] = [
                'cells' => [
                    $this->cell(''),
                    $this->cell($this->formatDistance($Half['km'])),
                    $this->cell(Duration::format($Half['s'])),
                    $this->cell($this->paceFormatter->value($pace)),
                    $this->cell($this->paceFormatter->compare($pace, $totalPace, false)),
                ],
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function cell(string|SignedDifference|null $content): array
    {
        return [
            'content' => $content,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function spanCell(string $content, int $colspan): array
    {
        return [
            'content' => $content,
            'colspan' => $colspan,
        ];
    }

    private function paceDifference(int $pace, bool $compareOnlyToDemanded = false): ?SignedDifference
    {
        if (
            ($compareOnlyToDemanded && $this->demandedPace <= 0)
            || ($this->achievedPaceActive === null && ! $this->hasAchievedPace)
        ) {
            return null;
        }

        return $this->paceFormatter->compare($pace, $this->referencePace(), false);
    }

    private function referencePace(): int
    {
        return $this->demandedPace > 0 ? $this->demandedPace : $this->achievedPaceActive ?? $this->achievedPace;
    }
}
