<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use Runalyze\Bundle\CoreBundle\Component\Activity\Data\ActivityDetails;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\SwimSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Laps\Lap;
use Runalyze\Bundle\CoreBundle\Component\Activity\Laps\Laps;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Duration;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Elevation;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\HeartRate;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Sport\InternalSport;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Runalyze\Bundle\CoreBundle\Services\Import\Parser\FitWorkoutStep;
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
        PaceUnit $paceUnit,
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
    }

    public function setAverage(int $secondsPerKilometer, ?Duration $time = null): void
    {
        $this->averageSecondsPerKilometer = $secondsPerKilometer;
        $this->AverageTime = $time;
    }

    /**
     * Data for the twig template `activity/tool/laps_table.html.twig`. Values that contain HTML are marked as safe.
     *
     * @return array<string, mixed>
     */
    public function templateData(): array
    {
        $laps = $this->Laps->objects();
        $activeLaps = array_filter($laps, static fn (Lap $lap): bool => $lap->isActive());

        return [
            'columns' => $this->columns(),
            'additional_columns' => $this->additionalColumns(),
            'rows' => $this->rows($laps),
            'has_active_and_inactive_laps' => $activeLaps !== [] && count($activeLaps) < count($laps),
            'show_intensity' => $this->showIntensity,
            'has_demanded_time' => $this->hasDemandedTime(),
            'has_demanded_pace' => $this->hasDemandedPace(),
            'average_time' => $this->AverageTime?->string(),
            'average_pace' => $this->html($this->paceFormatter->format($this->averageSecondsPerKilometer)),
            'number_of_measurements' => count($this->AdditionalKeys),
        ];
    }

    private function html(string $html): Markup
    {
        return new Markup($html, 'UTF-8');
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
     * @return list<array{label: string, sorter: string|null}>
     */
    private function columns(): array
    {
        $heartRate = $this->translator->trans('HR');
        $columns = [
            [
                'label' => '#',
                'sorter' => 'order',
            ],
        ];

        if ($this->showIntensity) {
            $columns[] = [
                'label' => $this->translator->trans('Type'),
                'sorter' => 'type',
            ];
        }

        $columns[] = [
            'label' => $this->translator->trans('Distance'),
            'sorter' => 'distance',
        ];
        $columns[] = [
            'label' => $this->translator->trans('Time'),
            'sorter' => 'resulttime',
        ];
        $columns[] = [
            'label' => $this->translator->trans('Lap'),
            'sorter' => 'distance',
        ];
        $columns[] = [
            'label' => $this->translator->trans('Duration'),
            'sorter' => 'resulttime',
        ];

        if ($this->hasDemandedTime()) {
            $columns[] = [
                'label' => $this->translator->trans('Diff.'),
                'sorter' => null,
            ];
        }

        $columns[] = [
            'label' => $this->paceFormatter->isTimeFormat() ? $this->translator->trans('Pace') : $this->translator->trans('Speed'),
            'sorter' => null,
        ];

        if ($this->hasDemandedPace()) {
            $columns[] = [
                'label' => $this->translator->trans('Diff.'),
                'sorter' => null,
            ];
        }

        $columns[] = [
            'label' => $this->translator->trans('avg.') . ' ' . $heartRate,
            'sorter' => null,
        ];
        $columns[] = [
            'label' => $this->translator->trans('max.') . ' ' . $heartRate,
            'sorter' => null,
        ];
        $columns[] = [
            'label' => $this->translator->trans('elevation'),
            'sorter' => 'false',
        ];

        return $columns;
    }

    /**
     * @return list<string|Markup>
     */
    private function additionalColumns(): array
    {
        return [
            ...array_map(fn (int|string $key): string|Markup => $this->labelForAdditionalValue((string) $key), array_values($this->AdditionalKeys)),
            ...array_map(ucfirst(...), $this->workoutKeys),
        ];
    }

    /**
     * @param array<int, Lap> $laps
     * @return list<array<string, mixed>>
     */
    private function rows(array $laps): array
    {
        $numbers = [
            'active' => 0,
            'inactive' => 0,
        ];
        $rows = [];

        foreach (array_values($laps) as $i => $lap) {
            $rows[] = [
                'is_active' => $lap->isActive(),
                'number' => ++$numbers[$lap->isActive() ? 'active' : 'inactive'],
                'values' => $this->valuesFor($lap),
                'measurements' => $lap->isActive() ? $this->measurementsFor($lap) : [],
                'workout_values' => $this->workoutValuesFor($i),
            ];
        }

        return $rows;
    }

    /**
     * @return list<string|Markup>
     */
    private function valuesFor(Lap $lap): array
    {
        $pace = $lap->paceInSecondsPerKilometer();
        $values = $this->showIntensity ? [$lap->getMode()->trans($this->translator)] : [];

        $values[] = $lap->hasTrackValues() ? $this->html($lap->trackDistance()->string()) : '-';
        $values[] = $lap->hasTrackValues() ? $lap->trackDuration()->string() : '-';
        $values[] = $this->html($lap->distance()->string());
        $values[] = $lap->duration()->string();

        if ($this->hasDemandedTime()) {
            $values[] = $this->html($lap->duration()->compareTo($this->DemandedTime, true));
        }

        $values[] = $pace !== null ? $this->html($this->paceFormatter->format($pace)) : '-';

        if ($this->hasDemandedPace()) {
            $values[] = $pace !== null ? $this->html($this->paceFormatter->compare($pace, (int) round($this->demandedSecondsPerKilometer))) : '-';
        }

        $values[] = $lap->hasHR() ? $this->html($lap->HRavg()->string()) : '-';
        $values[] = $lap->hasHR() ? $this->html($lap->HRmax()->string()) : '-';
        $values[] = $lap->hasElevation()
            ? '+' . Elevation::format($lap->elevationUp(), false, $this->distanceUnit) . '/-' . Elevation::format($lap->elevationDown(), false, $this->distanceUnit)
            : '-';

        return $values;
    }

    /**
     * @return list<Markup>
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
            fn (int|string $key): Markup => $this->html((string) match ($key) {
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
            }),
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
            ActivityDetails::VO2MAX => $this->html('VO<sub>2</sub>max'),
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
     * @return list<string|Markup>
     */
    private function workoutValuesFor(int $lapIndex): array
    {
        $values = $this->workoutValues[$lapIndex] ?? [];

        return array_map(function (string $key) use ($values): string|Markup {
            $value = $values[$key] ?? '';

            if (is_numeric($value) && str_contains($key, FitWorkoutStep::ADD_TARGET_SPEED)) {
                $metersPerSecond = $value / 1000;

                return $this->html($this->paceFormatter->format(PaceFormatter::secondsPerKilometer(1.0, $metersPerSecond)));
            }

            if (is_numeric($value) && str_contains($key, FitWorkoutStep::ADD_TARGET_HR)) {
                return $this->html($this->targetHeartRate((float) $value)->string());
            }

            return (string) $value;
        }, $this->workoutKeys);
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
