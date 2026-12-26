<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Table;

use Runalyze\Bundle\CoreBundle\Component\Activity\PaceFormatter;
use Runalyze\Bundle\CoreBundle\Component\Activity\Round\RoundCollection;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Distance;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Duration;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\SignedDifference;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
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
     * Data for the twig template `activity/training_view/table.html.twig`
     *
     * @return array<string, mixed>
     */
    public function templateData(): array
    {
        $splitRows = [];
        $hasDistance = $this->appendSplits($splitRows);

        $summaryRows = [];
        $this->appendGoalRow($summaryRows);

        if ($hasDistance) {
            $this->appendAverageRows($summaryRows);
            $this->appendHalfsRows($summaryRows);
        }

        return [
            'class' => 'fullwidth zebra-style',
            'wrapper_style' => '',
            'header' => $this->headerTemplateData(),
            'bodies' => [
                [
                    'rows' => $splitRows,
                ],
                [
                    'class' => 'top-spacer',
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
            $this->headerCell(''),
            $this->headerCell($this->translator->trans('Distance')),
            $this->headerCell($this->translator->trans('Time')),
            $this->headerCell($this->translator->trans('Pace')),
            $this->headerCell($this->translator->trans('diff')),
        ];
    }

    /**
     * Append all splits as rows, separated by an empty line if only active laps are shown.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return bool whether any split comes with distance/pace
     */
    private function appendSplits(array &$rows): bool
    {
        $i = 0;
        $separated = false;
        $hasDistance = false;

        $showOnlyActive = $this->Splits->hasActiveAndInactiveRounds() && $this->Splits->hasActiveRounds(2);

        foreach ($this->Splits as $Split) {
            if ($showOnlyActive && ! $Split->isActive()) {
                if (! $separated && ($i > 0)) {
                    $rows[] = $this->separatorRow('space-line');
                    $rows[] = $this->separatorRow('space-line zebra-corrector');
                    $separated = true;
                }

                continue;
            }

            $separated = false;

            $pace = PaceFormatter::secondsPerKilometer($Split->getDuration(), $Split->getDistance());

            if ($Split->getDistance() > 0) {
                $hasDistance = true;
            }

            $rows[] = [
                'class' => 'r',
                'style' => '',
                'cells' => [
                    $this->numberCell(++$i),
                    $this->cell($hasDistance ? $this->formatDistance($Split->getDistance()) : ''),
                    $this->cell(Duration::format($Split->getDuration())),
                    $hasDistance ? $this->paceCell($pace) : $this->cell(''),
                    $this->cell($hasDistance ? $this->paceDifference($pace) : ''),
                ],
            ];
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
            'class' => 'small r no-zebra',
            'style' => '',
            'cells' => [
                $this->spanCell($this->translator->trans('Goal') . ': ', 3),
                $this->cell($this->paceFormatter->format($this->demandedPace)),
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
                'class' => 'small r no-zebra',
                'style' => '',
                'cells' => [
                    $this->spanCell($this->translator->trans('Average (active)') . ': ', 3),
                    $this->cell($this->paceFormatter->format($this->achievedPaceActive)),
                    $this->cell($this->paceDifference($this->achievedPaceActive, true)),
                ],
            ];
        }

        $rows[] = [
            'class' => 'small r no-zebra',
            'style' => '',
            'cells' => [
                $this->spanCell($this->translator->trans('Average (total)') . ': ', 3),
                $this->cell($this->paceFormatter->format($this->achievedPace)),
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
            'class' => 'no-zebra',
            'style' => '',
            'cells' => [$this->spanCell("\u{A0}", 5)],
        ];
        $rows[] = [
            'class' => 'b bottom-spacer no-zebra',
            'style' => '',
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
                'class' => 'r',
                'style' => '',
                'cells' => [
                    $this->cell(''),
                    $this->cell($this->formatDistance($Half['km'])),
                    $this->cell(Duration::format($Half['s'])),
                    $this->cell($this->paceFormatter->format($pace)),
                    $this->cell($this->paceFormatter->compare($pace, $totalPace)),
                ],
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function separatorRow(string $class): array
    {
        return [
            'class' => $class,
            'style' => '',
            'cells' => [$this->spanCell('', 5)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function numberCell(int $num): array
    {
        return [
            'class' => 'c',
            'style' => '',
            'content' => $num . '.',
        ];
    }

    /**
     * Cell without a class key, so that the template's default class for
     * header cells (r, i.e. right aligned) is applied.
     *
     * @return array<string, mixed>
     */
    private function headerCell(string $content): array
    {
        return [
            'style' => '',
            'content' => $content,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function cell(string|SignedDifference|null $content): array
    {
        return [
            'class' => '',
            'style' => '',
            'content' => $content,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function paceCell(int $pace): array
    {
        return [
            ...$this->cell($this->paceFormatter->value($pace)),
            'unit' => $this->paceFormatter->appendix(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function spanCell(string $content, int $colspan): array
    {
        return [
            'class' => '',
            'style' => '',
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

        if ($this->demandedPace > 0) {
            return $this->paceFormatter->compare($pace, $this->demandedPace);
        }

        if ($this->achievedPaceActive !== null) {
            return $this->paceFormatter->compare($pace, $this->achievedPaceActive);
        }

        return $this->paceFormatter->compare($pace, $this->achievedPace);
    }
}
