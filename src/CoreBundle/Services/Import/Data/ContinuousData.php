<?php

namespace Runalyze\Bundle\CoreBundle\Services\Import\Data;

use Runalyze\Bundle\CoreBundle\Component\Activity\StrokeType;
use Runalyze\Model\Trackdata\Entity as TrackdataEntity;
use RuntimeException;

final class ContinuousData
{
    /**
     * @var array<int, float|int|null> [s]
     */
    public array $Time = [];

    /**
     * @var array<int, float|int|null> [km]
     */
    public array $Distance = [];

    /**
     * @var array<int, float|int|null> [°]
     */
    public array $Latitude = [];

    /**
     * @var array<int, float|int|null> [°]
     */
    public array $Longitude = [];

    /**
     * @var array<int, float|int|null> [m]
     */
    public array $Altitude = [];

    public ?bool $IsAltitudeDataBarometric = null;

    /**
     * @var array<int, float|int|null> [bpm]
     */
    public array $HeartRate = [];

    /**
     * @var array<int, float|int|null> [rpm]
     */
    public array $Cadence = [];

    /**
     * @var array<int, float|int|null> [W]
     */
    public array $Power = [];

    /**
     * @var array<int, float|int|null> [°C]
     */
    public array $Temperature = [];

    /**
     * @var array<int, float|int|null> [ms]
     */
    public array $GroundContactTime = [];

    /**
     * @var array<int, float|int|null> [mm]
     */
    public array $VerticalOscillation = [];

    /**
     * @var array<int, float|int|null> [%ooL]
     */
    public array $GroundContactBalance = [];

    /**
     * @var array<int, float|int|null> [%SmO2]
     */
    public array $MuscleOxygenation = [];

    /**
     * @var array<int, float|int|null> [%SmO2]
     */
    public array $MuscleOxygenation_2 = [];

    /**
     * @var array<int, float|int|null> [100 * g/dL]
     */
    public array $TotalHaemoglobin = [];

    /**
     * @var array<int, float|int|null> [100 * g/dL]
     */
    public array $TotalHaemoglobin_2 = [];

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
     * @return list<string>
     */
    public function getPropertyNamesOfArrays(): array
    {
        return array_keys(array_filter(get_object_vars($this), is_array(...)));
    }

    /**
     * @return list<string>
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

    /**
     * Takes over the values that are missing here. Barometric altitudes are preferred.
     *
     * @throws RuntimeException if both have a different number of points
     */
    public function fillFrom(self $other): void
    {
        $length = $this->getLength();
        $otherLength = $other->getLength();
        if ($length > 0 && $otherLength > 0 && $length !== $otherLength) {
            throw new RuntimeException('Continuous data of different lengths cannot be merged.');
        }

        if ($other->IsAltitudeDataBarometric === true && $other->Altitude !== []) {
            $this->Altitude = [];
        }

        if ($this->Altitude === []) {
            $this->IsAltitudeDataBarometric = $other->IsAltitudeDataBarometric;
        }

        foreach ($this->getPropertyNamesOfArrays() as $property) {
            if ($this->{$property} === []) {
                $this->{$property} = $other->{$property};
            }
        }
    }

    public function toTrackdata(): TrackdataEntity
    {
        return new TrackdataEntity([
            TrackdataEntity::TIME => $this->Time,
            TrackdataEntity::HEARTRATE => $this->HeartRate,
            TrackdataEntity::CADENCE => $this->Cadence,
            TrackdataEntity::POWER => $this->Power,
            TrackdataEntity::TEMPERATURE => $this->Temperature,
            TrackdataEntity::GROUNDCONTACT => $this->GroundContactTime,
            TrackdataEntity::VERTICAL_OSCILLATION => $this->VerticalOscillation,
            TrackdataEntity::GROUNDCONTACT_BALANCE => $this->GroundContactBalance,
            TrackdataEntity::SMO2_0 => $this->MuscleOxygenation,
            TrackdataEntity::SMO2_1 => $this->MuscleOxygenation_2,
            TrackdataEntity::THB_0 => $this->TotalHaemoglobin,
            TrackdataEntity::THB_1 => $this->TotalHaemoglobin_2,
            TrackdataEntity::IMPACT_GS_LEFT => $this->ImpactGsLeft,
            TrackdataEntity::IMPACT_GS_RIGHT => $this->ImpactGsRight,
            TrackdataEntity::BRAKING_GS_LEFT => $this->BrakingGsLeft,
            TrackdataEntity::BRAKING_GS_RIGHT => $this->BrakingGsRight,
            TrackdataEntity::FOOTSTRIKE_TYPE_LEFT => $this->FootstrikeTypeLeft,
            TrackdataEntity::FOOTSTRIKE_TYPE_RIGHT => $this->FootstrikeTypeRight,
            TrackdataEntity::PRONATION_EXCURSION_LEFT => $this->PronationExcursionLeft,
            TrackdataEntity::PRONATION_EXCURSION_RIGHT => $this->PronationExcursionRight,
            TrackdataEntity::PERFORMANCE_CONDITION => $this->PerformanceCondition,
            TrackdataEntity::RESPIRATION_RATE => $this->RespirationRate,
        ]);
    }
}
