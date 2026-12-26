<?php

namespace Runalyze\Parser\Activity\Common\Data;

use Runalyze\Bundle\CoreBundle\Component\Activity\StrokeType;

class ContinuousData
{
    /**
     * @var array<int, float|int|null> [s]
     */
    public $Time = [];

    /**
     * @var array<int, float|int|null> [km]
     */
    public $Distance = [];

    /**
     * @var array<int, float|int|null> [°]
     */
    public $Latitude = [];

    /**
     * @var array<int, float|int|null> [°]
     */
    public $Longitude = [];

    /**
     * @var array<int, float|int|null> [m]
     */
    public $Altitude = [];

    public ?bool $IsAltitudeDataBarometric = null;

    /**
     * @var array<int, float|int|null> [bpm]
     */
    public $HeartRate = [];

    /**
     * @var array<int, float|int|null> [rpm]
     */
    public $Cadence = [];

    /**
     * @var array<int, float|int|null> [W]
     */
    public $Power = [];

    /**
     * @var array<int, float|int|null> [°C]
     */
    public $Temperature = [];

    /**
     * @var array<int, float|int|null> [ms]
     */
    public $GroundContactTime = [];

    /**
     * @var array<int, float|int|null> [mm]
     */
    public $VerticalOscillation = [];

    /**
     * @var array<int, float|int|null> [%ooL]
     */
    public $GroundContactBalance = [];

    /**
     * @var array<int, float|int|null> [%SmO2]
     */
    public $MuscleOxygenation = [];

    /**
     * @var array<int, float|int|null> [%SmO2]
     */
    public $MuscleOxygenation_2 = [];

    /**
     * @var array<int, float|int|null> [100 * g/dL]
     */
    public $TotalHaemoglobin = [];

    /**
     * @var array<int, float|int|null> [100 * g/dL]
     */
    public $TotalHaemoglobin_2 = [];

    /**
     * @var array<int, float|null> [G]
     */
    public array $ImpactGsLeft = [];

    /**
     * @var array<int, float|null> [G]
     */
    public array $ImpactGsRight = [];

    /**
     * @var array<int, float|null> [G]
     */
    public array $BrakingGsLeft = [];

    /**
     * @var array<int, float|null> [G]
     */
    public array $BrakingGsRight = [];

    /**
     * @var array<int, int|null> [°]
     */
    public array $FootstrikeTypeLeft = [];

    /**
     * @var array<int, int|null> [°]
     */
    public array $FootstrikeTypeRight = [];

    /**
     * @var array<int, float|null> [°]
     */
    public array $PronationExcursionLeft = [];

    /**
     * @var array<int, float|null> [°]
     */
    public array $PronationExcursionRight = [];

    /**
     * @var array<int, int|null> [n]
     */
    public array $PerformanceCondition = [];

    /**
     * @var array<int, float|null> [pm]
     */
    public array $RespirationRate = [];

    /**
     * @var array<int, float|int|null> [%ooL]
     */
    public array $LeftRightBalance = [];

    /**
     * @var array<int, float|int|null> [-]
     */
    public array $Strokes = [];

    /**
     * @see StrokeType
     * @var array<int, float|int|null>
     */
    public array $StrokeType = [];

    /**
     * @return array<int, string>
     */
    public function getPropertyNamesOfArrays(): array
    {
        return [
            'Time',
            'Distance',
            'Latitude',
            'Longitude',
            'Altitude',
            'HeartRate',
            'Cadence',
            'Power',
            'Temperature',
            'GroundContactTime',
            'VerticalOscillation',
            'GroundContactBalance',
            'MuscleOxygenation',
            'MuscleOxygenation_2',
            'TotalHaemoglobin',
            'TotalHaemoglobin_2',
            'ImpactGsLeft',
            'ImpactGsRight',
            'BrakingGsLeft',
            'BrakingGsRight',
            'FootstrikeTypeLeft',
            'FootstrikeTypeRight',
            'PronationExcursionLeft',
            'PronationExcursionRight',
            'PerformanceCondition',
            'RespirationRate',
            'LeftRightBalance',
            'Strokes',
            'StrokeType',
        ];
    }

    /**
     * @return array<int, string>
     */
    public function getPropertyNamesOfArraysThatShouldNotContainZeros(): array
    {
        return [
            'HeartRate',
            'GroundContactTime',
            'GroundContactBalance',
            'MuscleOxygenation',
            'MuscleOxygenation_2',
            'TotalHaemoglobin',
            'TotalHaemoglobin_2',
            'ImpactGsLeft',
            'ImpactGsRight',
            'BrakingGsLeft',
            'BrakingGsRight',
            'FootstrikeTypeLeft',
            'FootstrikeTypeRight',
            'PronationExcursionLeft',
            'PronationExcursionRight',
            'LeftRightBalance',
        ];
    }

    /**
     * @return int size of first non-empty array property
     */
    public function getLength(): int
    {
        foreach ($this->getPropertyNamesOfArrays() as $property) {
            if (! empty($this->{$property})) {
                return count($this->{$property});
            }
        }

        return 0;
    }

    public function isEmpty(): bool
    {
        return array_all($this->getPropertyNamesOfArrays(), fn (string $property): bool => empty($this->{$property}));
    }

    /**
     * @return float|null [s]
     */
    public function getTotalDuration(): ?float
    {
        if ($this->Time !== [] && end($this->Time) > 0.0) {
            return end($this->Time);
        }

        return null;
    }

    /**
     * @return float|null [km]
     */
    public function getTotalDistance(): ?float
    {
        if ($this->Distance !== [] && end($this->Distance) > 0.0) {
            return end($this->Distance);
        }

        return null;
    }

    /**
     * @return int|null [bpm]
     */
    public function getMaximalHeartRate(): ?int
    {
        $maximum = $this->HeartRate === [] ? null : max($this->HeartRate);

        return $maximum === null ? null : (int) $maximum;
    }

    /**
     * @return int|null [W]
     */
    public function getMaximalPower(): ?int
    {
        $maximum = $this->Power === [] ? null : max($this->Power);

        return $maximum === null ? null : (int) $maximum;
    }
}
