<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Data;

use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\PaceCalculator;
use Runalyze\Bundle\CoreBundle\Component\Activity\Pause\Pause as ParserPause;
use Runalyze\Bundle\CoreBundle\Component\Activity\Pause\PauseCollection;
use Runalyze\Bundle\CoreBundle\Component\Activity\Tool\RunningDynamics;

/**
 * !!!! #TSC if you add a new array which can contain only 0, exclude it in the
 * #checkArraySizes like TEMPERATURE or PERFORMANCE_CONDITION !!!!!!!!!!!!!!!!!
 */
final class TrackSeries extends AbstractData implements LoopableSeries
{
    public const string ACTIVITYID = 'activityid';

    public const string TIME = 'time';

    public const string DISTANCE = 'distance';

    /**
     * pace - must be calculated (not in db!)
     */
    public const string PACE = 'pace';

    public const string HEARTRATE = 'heartrate';

    public const string CADENCE = 'cadence';

    /**
     * stridelength - must be calculated (not in db!)
     */
    public const string STRIDE_LENGTH = 'stridelength';

    public const string POWER = 'power';

    public const string TEMPERATURE = 'temperature';

    public const string GROUNDCONTACT = 'groundcontact';

    public const string VERTICAL_OSCILLATION = 'vertical_oscillation';

    /**
     * vertical ratio - must be calculated (not in db!)
     */
    public const string VERTICAL_RATIO = 'vertical_ratio';

    public const string GROUNDCONTACT_BALANCE = 'groundcontact_balance';

    public const string SMO2_0 = 'smo2_0';

    public const string SMO2_1 = 'smo2_1';

    public const string THB_0 = 'thb_0';

    public const string THB_1 = 'thb_1';

    public const string IMPACT_GS_LEFT = 'impact_gs_left';

    public const string IMPACT_GS_RIGHT = 'impact_gs_right';

    public const string BRAKING_GS_LEFT = 'braking_gs_left';

    public const string BRAKING_GS_RIGHT = 'braking_gs_right';

    public const string FOOTSTRIKE_TYPE_LEFT = 'footstrike_type_left';

    public const string FOOTSTRIKE_TYPE_RIGHT = 'footstrike_type_right';

    public const string PRONATION_EXCURSION_LEFT = 'pronation_excursion_left';

    public const string PRONATION_EXCURSION_RIGHT = 'pronation_excursion_right';

    public const string PERFORMANCE_CONDITION = 'performance_condition';

    public const string RESPIRATION_RATE = 'respiration_rate';

    public const string PAUSES = 'pauses';

    /**
     * Largest duration that can be stored for an activity [s]
     */
    private const float MAX_STORED_TIME = 1_000_000.0;

    /**
     * Largest distance that can be stored for an activity [km]
     */
    private const float MAX_STORED_DISTANCE = 10_000.0;

    private PauseCollection $Pauses;

    #[\Override]
    protected bool $checkArraySizes = true;

    private bool $hasTheoreticalPace = false;

    public function __clone()
    {
        $this->Pauses = clone $this->Pauses;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(array $data = [])
    {
        parent::__construct($data);

        $this->calculatePaceArray();
        $this->calculateStrideLengthArray();
        $this->calculateVerticalRatioArray();
        $this->readPauses();
    }

    /**
     * @param array<string, mixed> $row stored values, which may be incomplete or invalid
     */
    public static function fromDatabase(array $row): self
    {
        $columns = array_values(array_diff(self::allDatabaseProperties(), [self::ACTIVITYID, self::PAUSES]));
        $row = StoredSeries::withNumericValues($row, $columns);
        $row = StoredSeries::withNumericValues($row, [self::TIME], self::MAX_STORED_TIME);
        $row = StoredSeries::withNumericValues($row, [self::DISTANCE], self::MAX_STORED_DISTANCE);
        $row = StoredSeries::withoutDecreasingValues($row, [self::TIME, self::DISTANCE]);

        return new self(StoredSeries::withEqualSizes($row, $columns));
    }

    /**
     * @throws \RuntimeException
     */
    protected function checkArraySizes(): void
    {
        foreach ($this->properties() as $key) {
            if ($this->isArray($key)) {
                try {
                    // #TSC temp & perf-cond can have only 0 values in the array, so exclude it
                    if ($key != self::TEMPERATURE && $key != self::PERFORMANCE_CONDITION
                        && ! empty($this->Data[$key]) && max($this->Data[$key]) == 0) {
                        $this->Data[$key] = [];
                    }

                    // TODO: Move all these fixes to a new script to correct defect activities
                    if ($key == self::TIME && ! empty($this->Data[$key]) && min($this->Data[$key]) < 0) {
                        $this->Data[$key] = [];
                    }

                    $count = count($this->Data[$key]);

                    if ($key == self::DISTANCE && $count > 0) {
                        $this->fixDistanceArray();
                    }

                    if (($key == self::HEARTRATE || $key == self::CADENCE) && $this->numberOfPoints > 0 && $count > 0) {
                        if ($count === 1 + $this->numberOfPoints) {
                            $this->Data[$key] = array_slice($this->Data[$key], 1);
                        } elseif ($count === $this->numberOfPoints - 1) {
                            array_unshift($this->Data[$key], $this->Data[$key][0]);
                        }
                    } else {
                        $this->checkArraySize($count);
                    }
                } catch (\RuntimeException $E) {
                    throw new \RuntimeException($E->getMessage() . ' (for ' . $key . ')', $E->getCode(), $E);
                }
            }
        }
    }

    private function fixDistanceArray(): void
    {
        foreach ($this->Data[self::DISTANCE] as $i => $dist) {
            if ($i > 0 && $dist == 0) {
                $this->Data[self::DISTANCE][$i] = $this->Data[self::DISTANCE][$i - 1];
            }
        }
    }

    private function readPauses(): void
    {
        $this->Pauses = new PauseCollection();

        $data = $this->Data[self::PAUSES] ?? null;

        if (is_string($data) && $data !== '') {
            $data = json_decode($data, true);
        }

        if (is_array($data)) {
            foreach (array_filter($data, is_array(...)) as $row) {
                $Pause = new ParserPause((int) ($row['time'] ?? 0), (float) ($row['duration'] ?? 0));

                if (array_key_exists('hr-start', $row) || array_key_exists('hr-end', $row)) {
                    $Pause->setHeartRateDetails(
                        isset($row['hr-start']) ? (int) $row['hr-start'] : null,
                        isset($row['hr-end']) ? (int) $row['hr-end'] : null
                    );
                }

                $this->Pauses->add($Pause);
            }
        }
    }

    /**
     * @return array<int, string>
     */
    public static function allDatabaseProperties(): array
    {
        return [
            self::ACTIVITYID,
            self::TIME,
            self::DISTANCE,
            self::HEARTRATE,
            self::CADENCE,
            self::POWER,
            self::TEMPERATURE,
            self::GROUNDCONTACT,
            self::VERTICAL_OSCILLATION,
            self::GROUNDCONTACT_BALANCE,
            self::SMO2_0,
            self::SMO2_1,
            self::THB_0,
            self::THB_1,
            self::IMPACT_GS_LEFT,
            self::IMPACT_GS_RIGHT,
            self::BRAKING_GS_LEFT,
            self::BRAKING_GS_RIGHT,
            self::FOOTSTRIKE_TYPE_LEFT,
            self::FOOTSTRIKE_TYPE_RIGHT,
            self::PRONATION_EXCURSION_LEFT,
            self::PRONATION_EXCURSION_RIGHT,
            self::PERFORMANCE_CONDITION,
            self::RESPIRATION_RATE,
            self::PAUSES,
        ];
    }

    /**
     * @return array<int, string>
     */
    public function properties(): array
    {
        return array_merge(
            [
                self::PACE,
                self::STRIDE_LENGTH,
                self::VERTICAL_RATIO,
            ],
            self::allDatabaseProperties()
        );
    }

    public function isArray(string $key): bool
    {
        return $key !== self::PAUSES && $key !== self::ACTIVITYID;
    }

    protected function canBeNull(string $key): bool
    {
        return match ($key) {
            self::TIME, self::DISTANCE, self::HEARTRATE, self::CADENCE, self::POWER, self::TEMPERATURE, self::GROUNDCONTACT, self::VERTICAL_OSCILLATION, self::GROUNDCONTACT_BALANCE, self::SMO2_0, self::SMO2_1, self::THB_0, self::THB_1, self::IMPACT_GS_LEFT, self::IMPACT_GS_RIGHT, self::BRAKING_GS_LEFT, self::BRAKING_GS_RIGHT, self::FOOTSTRIKE_TYPE_LEFT, self::FOOTSTRIKE_TYPE_RIGHT, self::PRONATION_EXCURSION_LEFT, self::PRONATION_EXCURSION_RIGHT, self::PERFORMANCE_CONDITION, self::RESPIRATION_RATE, self::PAUSES => true,
            default => false,
        };
    }

    protected function ignoreNonEmptyValue(string $key): bool
    {
        return $key === self::ACTIVITYID;
    }

    public function clear(): void
    {
        parent::clear();

        $this->Pauses->clear();
    }

    protected function canSet(string $key): bool
    {
        return $key !== self::PAUSES;
    }

    /**
     * Existing values are returned as-is, i.e. null for gaps within nullable arrays.
     */
    public function at(int $index, string $key): mixed
    {
        if (! is_array($this->Data[$key]) || ! array_key_exists($index, $this->Data[$key])) {
            throw new \OutOfBoundsException("Undefined offset: {$index}");
        }

        return $this->Data[$key][$index];
    }

    /**
     * @return array<int, float|int|numeric-string|null> unit: [s]
     */
    public function time(): array
    {
        return $this->Data[self::TIME] ?? [];
    }

    public function totalTime(): int
    {
        if (empty($this->Data[self::TIME])) {
            return 0;
        }

        return (int) $this->Data[self::TIME][$this->numberOfPoints - 1];
    }

    /**
     * @return array<int, float|int|numeric-string|null> unit: [km]
     */
    public function distance(): array
    {
        return $this->Data[self::DISTANCE] ?? [];
    }

    public function totalDistance(): float
    {
        return (float) ($this->Data[self::DISTANCE][$this->numberOfPoints - 1] ?? 0.0);
    }

    public function totalPace(): float
    {
        if (! empty($this->Data[self::DISTANCE])) {
            return $this->totalTime() / $this->totalDistance();
        }

        return 0.0;
    }

    /**
     * @return array<int, float|int|numeric-string|null> unit: [s/km]
     */
    public function pace(): array
    {
        return $this->Data[self::PACE] ?? [];
    }

    /**
     * Theoretical pace will force the loop to ignore distance data for average pace
     * @param array<int, float|int|numeric-string|null> $data
     */
    public function setTheoreticalPace(array $data, bool $flag = true): void
    {
        $this->set(self::PACE, $data);

        $this->hasTheoreticalPace = $flag;
    }

    public function hasTheoreticalPace(): bool
    {
        return $this->hasTheoreticalPace;
    }

    /**
     * @return array<int, float|int|numeric-string|null> unit: [bpm]
     */
    public function heartRate(): array
    {
        return $this->Data[self::HEARTRATE] ?? [];
    }

    /**
     * @return array<int, float|int|numeric-string|null> unit: [rpm]
     */
    public function cadence(): array
    {
        return $this->Data[self::CADENCE] ?? [];
    }

    /**
     * @return array<int, float|int|numeric-string|null> unit: [cm]
     */
    public function strideLength(): array
    {
        return $this->Data[self::STRIDE_LENGTH] ?? [];
    }

    /**
     * @return array<int, float|int|numeric-string|null> unit: [W]
     */
    public function power(): array
    {
        return $this->Data[self::POWER] ?? [];
    }

    /**
     * @return array<int, float|int|numeric-string|null> unit: [°C]
     */
    public function temperature(): array
    {
        return $this->Data[self::TEMPERATURE] ?? [];
    }

    /**
     * @return array<int, float|int|numeric-string|null> unit: [ms]
     */
    public function groundcontact(): array
    {
        return $this->Data[self::GROUNDCONTACT] ?? [];
    }

    /**
     * @return array<int, float|int|numeric-string|null> unit: [mm]
     */
    public function verticalOscillation(): array
    {
        return $this->Data[self::VERTICAL_OSCILLATION] ?? [];
    }

    /**
     * @return array<int, float|int|numeric-string|null> unit: [%*100]
     */
    public function groundContactBalance(): array
    {
        return $this->Data[self::GROUNDCONTACT_BALANCE] ?? [];
    }

    /**
     * @return array<int, float|int|numeric-string|null> unit: [%]
     */
    public function verticalRatio(): array
    {
        return $this->Data[self::VERTICAL_RATIO] ?? [];
    }

    /**
     * @return array<int, float|int|numeric-string|null> unit: [G]
     */
    public function impactGsLeft(): array
    {
        return $this->Data[self::IMPACT_GS_LEFT] ?? [];
    }

    /**
     * @return array<int, float|int|numeric-string|null> unit: [G]
     */
    public function impactGsRight(): array
    {
        return $this->Data[self::IMPACT_GS_RIGHT] ?? [];
    }

    /**
     * @return array<int, float|int|numeric-string|null> unit: [G]
     */
    public function brakingGsLeft(): array
    {
        return $this->Data[self::BRAKING_GS_LEFT] ?? [];
    }

    /**
     * @return array<int, float|int|numeric-string|null> unit: [G]
     */
    public function brakingGsRight(): array
    {
        return $this->Data[self::BRAKING_GS_RIGHT] ?? [];
    }

    /**
     * @return array<int, float|int|numeric-string|null> unit: [G]
     */
    public function footstrikeTypeLeft(): array
    {
        return $this->Data[self::FOOTSTRIKE_TYPE_LEFT] ?? [];
    }

    /**
     * @return array<int, float|int|numeric-string|null> unit: [G]
     */
    public function footstrikeTypeRight(): array
    {
        return $this->Data[self::FOOTSTRIKE_TYPE_RIGHT] ?? [];
    }

    /**
     * @return array<int, float|int|numeric-string|null> unit: [°]
     */
    public function pronationExcursionLeft(): array
    {
        return $this->Data[self::PRONATION_EXCURSION_LEFT] ?? [];
    }

    /**
     * @return array<int, float|int|numeric-string|null> unit: [°]
     */
    public function pronationExcursionRight(): array
    {
        return $this->Data[self::PRONATION_EXCURSION_RIGHT] ?? [];
    }

    public function hasRunScribeData(): bool
    {
        return ! empty($this->Data[self::IMPACT_GS_LEFT])
            || ! empty($this->Data[self::IMPACT_GS_RIGHT])
            || ! empty($this->Data[self::BRAKING_GS_LEFT])
            || ! empty($this->Data[self::BRAKING_GS_RIGHT])
            || ! empty($this->Data[self::FOOTSTRIKE_TYPE_LEFT])
            || ! empty($this->Data[self::FOOTSTRIKE_TYPE_RIGHT])
            || ! empty($this->Data[self::PRONATION_EXCURSION_LEFT])
            || ! empty($this->Data[self::PRONATION_EXCURSION_RIGHT]);
    }

    /**
     * @return array<int, float|int|numeric-string|null> unit: [n]
     */
    public function performanceCondition(): array
    {
        return $this->Data[self::PERFORMANCE_CONDITION] ?? [];
    }

    /**
     * @return array<int, float|int|numeric-string|null> unit: [perMinute]
     */
    public function respirationRate(): array
    {
        return $this->Data[self::RESPIRATION_RATE] ?? [];
    }

    public function pauses(): PauseCollection
    {
        return $this->Pauses;
    }

    public function hasPauses(): bool
    {
        return ! $this->Pauses->isEmpty();
    }

    public function calculatePaceArray(): void
    {
        if (! $this->has(self::PACE)) {
            $this->setCalculatedSeries(self::PACE, PaceCalculator::calculateSeries($this));
        }
    }

    private function calculateStrideLengthArray(): void
    {
        if (! $this->has(self::STRIDE_LENGTH)) {
            $this->setCalculatedSeries(self::STRIDE_LENGTH, $this->has(self::TIME) && $this->has(self::DISTANCE) && $this->has(self::CADENCE)
                ? RunningDynamics::strideLengths($this->time(), $this->distance(), $this->cadence())
                : []);
        }
    }

    private function calculateVerticalRatioArray(): void
    {
        if (! $this->has(self::VERTICAL_RATIO)) {
            $this->setCalculatedSeries(self::VERTICAL_RATIO, $this->has(self::VERTICAL_OSCILLATION) && $this->has(self::STRIDE_LENGTH)
                ? RunningDynamics::verticalRatios($this->verticalOscillation(), $this->strideLength())
                : []);
        }
    }

    /**
     * Setting an empty series would validate all other series again.
     *
     * @param array<int, float|int|null> $series
     */
    private function setCalculatedSeries(string $key, array $series): void
    {
        if ($series !== []) {
            $this->set($key, $series);
        }
    }
}
