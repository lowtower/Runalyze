<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\TrainingView\Table;

use Runalyze\Activity\Distance;
use Runalyze\Activity\Duration;
use Runalyze\Bundle\CoreBundle\Component\Activity\PaceFormatter;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceUnit;
use Runalyze\Model\Activity\Splits\Entity;
use Runalyze\Parameter\Application\DistanceUnitSystem;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @author Hannes Christiansen
 */
class SplitTable
{
    /**
     * @var list<array{s: float, km: float}>
     */
    protected array $Halfs = [];

    private readonly PaceFormatter $paceFormatter;

    protected int $demandedPace = 0;

    protected int $achievedPace;

    private bool $hasAchievedPace;

    protected ?int $achievedPaceActive = null;

    protected string $Code = '';

    public function __construct(
        protected Entity $Splits,
        AbstractPaceUnit $paceUnit,
        private readonly TranslatorInterface $translator,
        private readonly DistanceUnitSystem $distanceUnit
    ) {
        $this->paceFormatter = new PaceFormatter($paceUnit);
        $this->init();
    }

    private function formatDistance(float $distance): string
    {
        return new Distance($distance, $this->distanceUnit, $this->translator)->string(true, Distance::$DefaultDecimalsSplitTable);
    }

    public function display(): void
    {
        echo $this->code();
    }

    public function code(): string
    {
        $this->setCode();

        return $this->Code;
    }

    private function init(): void
    {
        $totalTime = $this->Splits->totalTime();
        $totalDistance = $this->Splits->totalDistance();
        $this->achievedPace = PaceFormatter::secondsPerKilometer($totalTime, $totalDistance);
        $this->hasAchievedPace = $totalTime > 0 && $totalDistance > 0.0;

        if ($this->Splits->hasActiveAndInactiveLaps()) {
            $timeActive = 0;
            $distanceActive = 0;

            foreach ($this->Splits->asArray() as $Split) {
                if ($Split->isActive()) {
                    $timeActive += $Split->time();
                    $distanceActive += $Split->distance();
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
            'warning' => '',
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

        $showOnlyActive = $this->Splits->hasActiveAndInactiveLaps() && $this->Splits->hasActiveLaps(2);

        foreach ($this->Splits->asArray() as $Split) {
            if ($showOnlyActive && ! $Split->isActive()) {
                if (! $separated && ($i > 0)) {
                    $rows[] = $this->separatorRow('space-line');
                    $rows[] = $this->separatorRow('space-line zebra-corrector');
                    $separated = true;
                }

                continue;
            }

            $separated = false;

            $pace = PaceFormatter::secondsPerKilometer($Split->time(), $Split->distance());

            if ($Split->distance() > 0) {
                $hasDistance = true;
            }

            $rows[] = [
                'class' => 'r',
                'style' => '',
                'cells' => [
                    $this->numberCell(++$i),
                    $this->cell($hasDistance ? $this->formatDistance($Split->distance()) : ''),
                    $this->cell(Duration::format($Split->time())),
                    $this->cell($hasDistance ? $this->paceFormatter->value($pace) . '<small>' . $this->paceFormatter->appendix() . '</small>' : ''),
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
            'cells' => [$this->spanCell('&nbsp;', 5)],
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
    private function cell(string $content): array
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
    private function spanCell(string $content, int $colspan): array
    {
        return [
            'class' => '',
            'style' => '',
            'content' => $content,
            'colspan' => $colspan,
        ];
    }

    public function setCode(): void
    {
        $data = $this->templateData();
        $this->Code = '<table class="fullwidth zebra-style"><thead><tr class="r">';

        foreach ($data['header'] as $cell) {
            $this->Code .= '<th>' . $cell['content'] . '</th>';
        }

        $this->Code .= '</tr></thead>';

        foreach ($data['bodies'] as $body) {
            $this->Code .= isset($body['class']) ? '<tbody class="' . $body['class'] . '">' : '<tbody>';

            foreach ($body['rows'] as $row) {
                $this->Code .= '<tr class="' . $row['class'] . '">';

                foreach ($row['cells'] as $cell) {
                    $this->Code .= '<td';

                    if (isset($cell['colspan'])) {
                        $this->Code .= ' colspan="' . $cell['colspan'] . '"';
                    }

                    if ($cell['class'] !== '') {
                        $this->Code .= ' class="' . $cell['class'] . '"';
                    }

                    $this->Code .= '>' . $cell['content'] . '</td>';
                }

                $this->Code .= '</tr>';
            }

            $this->Code .= '</tbody>';
        }

        $this->Code .= '</table>';
    }

    private function paceDifference(int $pace, bool $compareOnlyToDemanded = false): string
    {
        if (
            ($compareOnlyToDemanded && $this->demandedPace <= 0)
            || ($this->achievedPaceActive === null && ! $this->hasAchievedPace)
        ) {
            return '';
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
