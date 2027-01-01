<?php

declare(strict_types=1);

namespace App\Component\Activity;

use App\Component\Activity\Data\ActivityDetails;
use App\Component\Activity\Data\SwimSeries;
use App\Component\Activity\Laps\Lap;
use App\Component\Activity\Laps\Laps;
use App\Component\Activity\Value\Duration;
use App\Component\Activity\Value\Elevation;
use App\Component\Activity\Value\HeartRate;
use App\Component\Activity\Value\SignedDifference;
use App\Component\Configuration\Parameter\DistanceUnitSystem;
use App\Component\Sport\InternalSport;
use App\Component\Unit\PaceUnit;
use App\Services\Import\Parser\FitWorkoutStep;
use InvalidArgumentException;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Markup;

class LapWindowTable
{
    protected int $averageSecondsPerKilometer;

    private readonly PaceFormatter $paceFormatter;

    protected ?Duration $AverageTime = null;

    /**
     * @var array<int, int|string>
     */
    protected array $AdditionalKeys;

    /**
     * @var list<string>
     */
    private array $workoutKeys = [];

    /**
     * @var array<int, array<string, mixed>>
     */
    private array $workoutValues = [];

    private readonly bool $showIntensity;

    private readonly DistanceUnitSystem $distanceUnit;

    private readonly ActivityViewSettings $viewSettings;

    /**
     * @param array<string, mixed>|null $splitsAdditional
     */
    public function __construct(
        protected Laps $Laps,
        protected Duration $DemandedTime,
        private readonly float $demandedSecondsPerKilometer,
        private readonly PaceUnit $paceUnit,
        InternalSport $internalSport,
        private readonly TranslatorInterface $translator,
        ?array $splitsAdditional = null
    ) {
        $this->viewSettings = $this->Laps->viewSettings();
        $this->distanceUnit = $this->viewSettings->distanceUnitSystem();
        $this->paceFormatter = new PaceFormatter($paceUnit);
        $this->defineAdditionalKeys($internalSport === InternalSport::Running);

        // The additional values can only be assigned if there is one entry for each lap.
        if (! empty($splitsAdditional) && count($splitsAdditional['data']) === $this->Laps->num()) {
            $this->workoutKeys = array_map(strval(...), array_values($splitsAdditional['keys']));
            $this->workoutValues = array_values($splitsAdditional['data']);
        }

        $this->showIntensity = $this->Laps->hasMoreThanActiveOrRestLaps();
    }

    protected function defineAdditionalKeys(bool $isRunning): void
    {
        $additionalKeys = [];
        foreach ($this->Laps->objects() as $lap) {
            $additionalKeys = array_merge($additionalKeys, $lap->additionalValues());
        }

        $this->AdditionalKeys = array_keys($additionalKeys);

        if (! $isRunning) {
            $this->AdditionalKeys = array_diff($this->AdditionalKeys, [
                ActivityDetails::GROUNDCONTACT,
                ActivityDetails::GROUNDCONTACT_BALANCE,
                ActivityDetails::VERTICAL_OSCILLATION,
                ActivityDetails::VERTICAL_RATIO,
                ActivityDetails::STRIDE_LENGTH,
                ActivityDetails::VO2MAX,
            ]);
        }

        $this->AdditionalKeys = array_values($this->AdditionalKeys);
    }

    public function setAverage(int $secondsPerKilometer, ?Duration $time = null): void
    {
        $this->averageSecondsPerKilometer = $secondsPerKilometer;
        $this->AverageTime = $time;
    }

    /**
     * @return array<string, mixed>
     * @throws InvalidArgumentException if the sorting field is not available
     */
    public function templateData(string $sort = 'default', bool $ascending = true, bool $showInactive = true): array
    {
        $laps = $this->Laps->objects();
        $activeLaps = array_filter($laps, static fn (Lap $lap): bool => $lap->isActive());
        $columns = $this->columns();
        $additionalColumns = $this->additionalColumns();

        if ($sort !== 'default' && ! in_array($sort, array_column([...$columns, ...$additionalColumns], 'field'), true)) {
            throw new InvalidArgumentException('Unavailable lap sorting field.');
        }

        $rows = $this->rows($laps, $sort);
        if ($sort !== 'default') {
            usort($rows, static function (array $a, array $b) use ($ascending): int {
                $left = $a['comparisonKey'];
                $right = $b['comparisonKey'];
                if ($left === null || $right === null) {
                    return ($left === null) <=> ($right === null);
                }

                $comparison = (is_string($left) <=> is_string($right)) ?: (
                    is_string($left) && is_string($right) ? strnatcasecmp($left, $right) : $left <=> $right
                );

                return $ascending ? $comparison : -$comparison;
            });
        }

        return [
            'columns' => $columns,
            'additional_columns' => $additionalColumns,
            'rows' => $rows,
            'sort' => $sort,
            'ascending' => $ascending,
            'show_inactive' => $showInactive,
            'has_active_and_inactive_laps' => $activeLaps !== [] && count($activeLaps) < count($laps),
            'average_time' => $this->AverageTime?->string(),
            'average_pace' => $this->paceFormatter->format($this->averageSecondsPerKilometer),
            'number_of_measurements' => count($this->AdditionalKeys),
        ];
    }

    private function hasDemandedTime(): bool
    {
        return ! $this->DemandedTime->isZero();
    }

    private function hasDemandedPace(): bool
    {
        return $this->demandedSecondsPerKilometer > 0.0;
    }

    /**
     * @return list<array{label: string, field: string|null, sort_label?: string, full_label?: string}>
     */
    private function columns(): array
    {
        $heartRate = $this->translator->trans('HR');
        $paceLabel = $this->paceFormatter->isTimeFormat() ? $this->translator->trans('Pace') : $this->translator->trans('Speed');
        $differenceLabel = $this->translator->trans('Diff.');
        $columns = [
            [
                'label' => '#',
                'field' => 'number',
            ],
        ];

        if ($this->showIntensity) {
            $columns[] = [
                'label' => $this->translator->trans('Type'),
                'field' => 'type',
            ];
        }

        $columns[] = [
            'label' => $this->translator->trans('Distance'),
            'field' => 'distance',
        ];
        $columns[] = [
            'label' => $this->translator->trans('Time'),
            'field' => 'time',
        ];
        $columns[] = [
            'label' => $this->translator->trans('Lap'),
            'field' => 'lapDistance',
        ];
        $columns[] = [
            'label' => $this->translator->trans('Duration'),
            'field' => 'duration',
        ];

        if ($this->hasDemandedTime()) {
            $columns[] = [
                'label' => $differenceLabel,
                'full_label' => $this->translator->trans('Difference'),
                'field' => 'timeDifference',
                'sort_label' => $this->translator->trans('Duration') . ' ' . $differenceLabel,
            ];
        }

        $columns[] = [
            'label' => $paceLabel,
            'field' => 'pace',
        ];

        if ($this->hasDemandedPace()) {
            $columns[] = [
                'label' => $differenceLabel,
                'full_label' => $this->translator->trans('Difference'),
                'field' => 'paceDifference',
                'sort_label' => $paceLabel . ' ' . $differenceLabel,
            ];
        }

        $columns[] = [
            'label' => $this->translator->trans('avg.') . ' ' . $heartRate,
            'full_label' => $this->translator->trans('avg.') . ' ' . $this->translator->trans('Heart rate'),
            'field' => 'averageHeartRate',
        ];
        $columns[] = [
            'label' => $this->translator->trans('max.') . ' ' . $heartRate,
            'full_label' => $this->translator->trans('max.') . ' ' . $this->translator->trans('Heart rate'),
            'field' => 'maxHeartRate',
        ];
        $columns[] = [
            'label' => $this->translator->trans('elevation'),
            'field' => null,
        ];

        return $columns;
    }

    /**
     * @return list<array{label: string|Markup, field: string|null}>
     */
    private function additionalColumns(): array
    {
        $columns = [];
        foreach ($this->AdditionalKeys as $index => $key) {
            $label = $this->labelForAdditionalValue((string) $key);
            $columns[] = [
                'label' => $label,
                'field' => $label === '' ? null : 'measurement-' . $index,
            ];
        }
        foreach ($this->workoutKeys as $index => $key) {
            $columns[] = [
                'label' => ucfirst($key),
                'field' => 'workout-' . $index,
            ];
        }

        return $columns;
    }

    /**
     * @param array<int, Lap> $laps
     * @return list<array{comparisonKey: int|float|string|null, ...<string, mixed>}>
     */
    private function rows(array $laps, string $sort): array
    {
        $numbers = [
            'active' => 0,
            'inactive' => 0,
        ];
        $rows = [];

        foreach (array_values($laps) as $i => $lap) {
            $active = $lap->isActive();
            $number = ++$numbers[$active ? 'active' : 'inactive'];
            $measurements = $active ? $this->measurementsFor($lap) : [];
            $rows[] = [
                'is_active' => $active,
                'number' => $number,
                'values' => $this->valuesFor($lap),
                'measurements' => $measurements,
                'workout_values' => $this->workoutValuesFor($i),
                'comparisonKey' => $this->comparisonKey($lap, $i, $number + ($active ? 0 : count($laps)), $sort, $measurements),
            ];
        }

        return $rows;
    }

    /**
     * @param list<string> $measurements
     */
    private function comparisonKey(Lap $lap, int $index, int $number, string $field, array $measurements): int|float|string|null
    {
        $pace = $lap->paceInSecondsPerKilometer();
        $duration = $lap->duration()->seconds();

        if (str_starts_with($field, 'measurement-')) {
            $keyIndex = (int) substr($field, strlen('measurement-'));
            $value = $lap->additionalValues()[$this->AdditionalKeys[$keyIndex]] ?? null;

            return ($measurements[$keyIndex] ?? '') !== '' && is_numeric($value) ? (float) $value : null;
        }
        if (str_starts_with($field, 'workout-')) {
            $key = $this->workoutKeys[(int) substr($field, strlen('workout-'))];
            $value = $this->workoutValues[$index][$key] ?? null;
            if (is_numeric($value)) {
                if (str_contains($key, FitWorkoutStep::ADD_TARGET_SPEED)) {
                    $target = $this->workoutPace((float) $value);

                    return $target > 0 ? $this->paceUnit->fromBaseUnit($target) : null;
                }

                return (float) $value;
            }

            return is_string($value) && $value !== '' ? $value : null;
        }

        return match ($field) {
            'number' => $number,
            'type' => $lap->getMode()->trans($this->translator),
            'distance' => $lap->hasTrackValues() ? $lap->trackDistance()->kilometer() : null,
            'time' => $lap->hasTrackValues() ? $lap->trackDuration()->seconds() : null,
            'lapDistance' => $lap->distance()->kilometer(),
            'duration' => $duration,
            'timeDifference' => $duration !== 0.0 ? $this->DemandedTime->seconds() - $duration : null,
            'pace' => $pace !== null && $pace > 0 ? $this->paceUnit->fromBaseUnit($pace) : null,
            'paceDifference' => $pace !== null && $pace > 0 && round($this->demandedSecondsPerKilometer) > 0 ? $this->paceDifference($pace) : null,
            'averageHeartRate' => $lap->hasHR() ? $lap->HRavg()->inBPM() : null,
            'maxHeartRate' => $lap->hasHR() ? $lap->HRmax()->inBPM() : null,
            default => null,
        };
    }

    private function paceDifference(int $pace): float
    {
        $reference = $this->paceUnit->fromBaseUnit(round($this->demandedSecondsPerKilometer));
        $actual = $this->paceUnit->fromBaseUnit($pace);

        return $this->paceFormatter->isTimeFormat() ? $reference - $actual : $actual - $reference;
    }

    /**
     * @return list<string|SignedDifference|null>
     */
    private function valuesFor(Lap $lap): array
    {
        $pace = $lap->paceInSecondsPerKilometer();
        $values = $this->showIntensity ? [$lap->getMode()->trans($this->translator)] : [];

        $values[] = $lap->hasTrackValues() ? $lap->trackDistance()->string() : '-';
        $values[] = $lap->hasTrackValues() ? $lap->trackDuration()->string() : '-';
        $values[] = $lap->distance()->string();
        $values[] = $lap->duration()->string();

        if ($this->hasDemandedTime()) {
            $values[] = $lap->duration()->compareTo($this->DemandedTime, true);
        }

        $values[] = $pace !== null ? $this->paceFormatter->format($pace) : '-';

        if ($this->hasDemandedPace()) {
            $values[] = $pace !== null ? $this->paceFormatter->compare($pace, (int) round($this->demandedSecondsPerKilometer)) : '-';
        }

        $values[] = $lap->hasHR() ? $lap->HRavg()->string() : '-';
        $values[] = $lap->hasHR() ? $lap->HRmax()->string() : '-';
        $values[] = $lap->hasElevation()
            ? '+' . Elevation::format($lap->elevationUp(), false, $this->distanceUnit) . '/-' . Elevation::format($lap->elevationDown(), false, $this->distanceUnit)
            : '-';

        return $values;
    }

    /**
     * @return list<string>
     */
    private function measurementsFor(Lap $lap): array
    {
        $measurements = $lap->additionalValues();
        $dataview = new ActivityDataview(
            new ActivityDetails($measurements, $this->translator),
            $this->translator,
            $this->viewSettings
        );

        return array_map(
            fn (int|string $key): string => isset($measurements[$key]) ? (string) match ($key) {
                ActivityDetails::CADENCE => $dataview->cadence()
                    ->asString(),
                ActivityDetails::GROUNDCONTACT => $dataview->groundcontact(),
                ActivityDetails::GROUNDCONTACT_BALANCE => $dataview->groundcontactBalance(),
                ActivityDetails::VERTICAL_OSCILLATION => $dataview->verticalOscillation(),
                ActivityDetails::VERTICAL_RATIO => $dataview->verticalRatio(),
                ActivityDetails::STRIDE_LENGTH => $dataview->strideLength()
                    ->string(),
                ActivityDetails::VO2MAX => $dataview->vo2max(),
                ActivityDetails::POWER => $dataview->power(),
                SwimSeries::STROKE => round($measurements[$key], 1),
                ActivityDetails::TOTAL_STROKES, SwimSeries::SWOLF, SwimSeries::SWOLFCYCLES, 'lanes' => round($measurements[$key]),
                default => '',
            } : '',
            array_values($this->AdditionalKeys)
        );
    }

    private function labelForAdditionalValue(string $key): string|Markup
    {
        return match ($key) {
            ActivityDetails::CADENCE => $this->translator->trans('Cadence'),
            ActivityDetails::GROUNDCONTACT => $this->translator->trans('Ground contact time'),
            ActivityDetails::GROUNDCONTACT_BALANCE => $this->translator->trans('Ground contact balance'),
            ActivityDetails::VERTICAL_OSCILLATION => $this->translator->trans('Vertical oscillation'),
            ActivityDetails::VERTICAL_RATIO => $this->translator->trans('Vertical ratio'),
            ActivityDetails::STRIDE_LENGTH => $this->translator->trans('Stride length'),
            ActivityDetails::VO2MAX => new Markup('VO<sub>2</sub>max', 'UTF-8'),
            ActivityDetails::POWER => $this->translator->trans('Power'),
            'lanes' => '# ' . $this->translator->trans('Lanes'),
            SwimSeries::STROKE => '∅ ' . $this->translator->trans('Strokes') . '/' . $this->translator->trans('Track'),
            ActivityDetails::TOTAL_STROKES => $this->translator->trans('Total strokes'),
            SwimSeries::SWOLF => '∅ ' . $this->translator->trans('Swolf'),
            SwimSeries::SWOLFCYCLES => '∅ ' . $this->translator->trans('SWOLFcycles'),
            default => '',
        };
    }

    /**
     * Values of the FIT workout steps, the keys depend on the file.
     *
     * @return list<string>
     */
    private function workoutValuesFor(int $lapIndex): array
    {
        $values = $this->workoutValues[$lapIndex] ?? [];

        return array_map(function (string $key) use ($values): string {
            $value = $values[$key] ?? '';

            if (is_numeric($value) && str_contains($key, FitWorkoutStep::ADD_TARGET_SPEED)) {
                return $this->paceFormatter->format($this->workoutPace((float) $value));
            }

            if (is_numeric($value) && str_contains($key, FitWorkoutStep::ADD_TARGET_HR)) {
                return $this->targetHeartRate((float) $value)->string();
            }

            return (string) $value;
        }, $this->workoutKeys);
    }

    private function workoutPace(float $value): int
    {
        return PaceFormatter::secondsPerKilometer(1.0, $value / 1000);
    }

    private function targetHeartRate(float $beatsPerMinute): HeartRate
    {
        $firstLap = $this->Laps->at(0);
        $heartRate = $firstLap->hasHR() ? clone $firstLap->HRavg() : new HeartRate(
            null,
            preferredUnit: $this->viewSettings->heartRateUnit()
        );
        $heartRate->setBPM($beatsPerMinute);

        return $heartRate;
    }
}
