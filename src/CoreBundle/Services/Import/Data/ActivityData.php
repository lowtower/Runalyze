<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import\Data;

use Runalyze\Bundle\CoreBundle\Component\Activity\Pause\PauseCollection;
use Runalyze\Bundle\CoreBundle\Component\Activity\Round\RoundCollection;
use Runalyze\Bundle\CoreBundle\Component\Activity\Tool\TrackdataAverages;
use Runalyze\Model\Trackdata;

final class ActivityData
{
    /**
     * @var float|null [s]
     */
    public ?float $Duration = null;

    /**
     * @var float|null [s]
     */
    public ?float $ElapsedTime = null;

    /**
     * @var float|null [km]
     */
    public ?float $Distance = null;

    /**
     * @var int|null [m]
     */
    public ?int $Elevation = null;

    /**
     * @var int|null [m]
     */
    public ?int $ElevationAscent = null;

    /**
     * @var int|null [m]
     */
    public ?int $ElevationDescent = null;

    /**
     * @var int|null [kcal]
     */
    public ?int $EnergyConsumption = null;

    /**
     * @var int|null [kcal]
     */
    public ?int $EnergyInRest = null;

    public ?int $Trimp = null;

    /**
     * @var int|null [6 .. 20]
     */
    public ?int $RPE = null;

    /**
     * @var int|float|null [W]
     */
    public int|float|null $AvgPower = null;

    /**
     * @var int|null [W]
     */
    public ?int $MaxPower = null;

    /**
     * @var float|null [bpm]
     */
    public ?float $AvgHeartRate = null;

    /**
     * @var float|null [bpm]
     */
    public ?float $AvgHeartRateActive = null;

    /**
     * @var int|null [bpm]
     */
    public ?int $MaxHeartRate = null;

    /**
     * @var int|null [bpm]
     */
    public ?int $MaxHeartRateUser = null;

    /**
     * @var array<int, float|int|numeric-string|null>|null [bpm]
     */
    public ?array $HeartRateZoneBounds = null;

    /**
     * @var int|float|null [rpm]
     */
    public int|float|null $AvgCadence = null;

    /**
     * @var int|float|null [ms]
     */
    public int|float|null $AvgGroundContactTime = null;

    /**
     * @var int|float|null [%ooL]
     */
    public int|float|null $AvgGroundContactBalance = null;

    /**
     * @var int|float|null [mm]
     */
    public int|float|null $AvgVerticalOscillation = null;

    /**
     * @var int|float|null [G]
     */
    public int|float|null $AvgImpactGsLeft = null;

    /**
     * @var int|float|null [G]
     */
    public int|float|null $AvgImpactGsRight = null;

    /**
     * @var int|float|null [G]
     */
    public int|float|null $AvgBrakingGsLeft = null;

    /**
     * @var int|float|null [G]
     */
    public int|float|null $AvgBrakingGsRight = null;

    /**
     * @var float|null [°]
     */
    public ?float $AvgFootstrikeTypeLeft = null;

    /**
     * @var float|null [°]
     */
    public ?float $AvgFootstrikeTypeRight = null;

    /**
     * @var float|null [°]
     */
    public ?float $AvgPronationExcursionLeft = null;

    /**
     * @var float|null [°]
     */
    public ?float $AvgPronationExcursionRight = null;

    public ?int $PoolLength = null;

    public ?int $TotalStrokes = null;

    public ?int $TotalCycles = null;

    /**
     * @var int|null [°C]
     */
    public ?int $AvgTemperature = null;

    public ?int $AvgRespirationRate = null;

    public ?int $MaxRespirationRate = null;

    /**
     * @var array{keys: list<string>, data: list<array<string, mixed>|object>}|null
     */
    public ?array $SplitsAdditional = null;

    /**
     * @var array<int, array{t_s: float|int, dist_m: float|int, pp_t_s: float|int, pp_dist_m: float|int}>|null
     */
    public ?array $PaceGoal = null;

    public bool $WithGoal = false;

    /**
     * Takes over the values that are missing here.
     */
    public function fillFrom(self $other): void
    {
        foreach (get_object_vars($other) as $property => $value) {
            $this->{$property} ??= $value;
        }

        $this->WithGoal = $this->WithGoal || $other->WithGoal;
    }

    public function completeFromContinuousData(ContinuousData $data, RoundCollection $rounds): void
    {
        $this->completeTotalValuesFromContinuousData($data);
        $this->completeMaximalValuesFromContinuousData($data);
        $this->completeAverageValuesFromContinuousData($data, $rounds);
    }

    private function completeTotalValuesFromContinuousData(ContinuousData $data): void
    {
        $this->Duration ??= $data->getTotalDuration();

        $this->Distance ??= $data->getTotalDistance();
    }

    private function completeMaximalValuesFromContinuousData(ContinuousData $data): void
    {
        $this->MaxHeartRate ??= $data->getMaximalHeartRate();

        $this->MaxPower ??= $data->getMaximalPower();
    }

    private function completeAverageValuesFromContinuousData(ContinuousData $data, RoundCollection $rounds): void
    {
        if ($data->Time === []) {
            return;
        }

        try {
            $averages = new TrackdataAverages(
                $data->toTrackdata(),
                [
                    Trackdata\Entity::POWER,
                    Trackdata\Entity::HEARTRATE,
                    Trackdata\Entity::CADENCE,
                    Trackdata\Entity::GROUNDCONTACT,
                    Trackdata\Entity::VERTICAL_OSCILLATION,
                    Trackdata\Entity::GROUNDCONTACT_BALANCE,
                    Trackdata\Entity::IMPACT_GS_LEFT,
                    Trackdata\Entity::IMPACT_GS_RIGHT,
                    Trackdata\Entity::BRAKING_GS_LEFT,
                    Trackdata\Entity::BRAKING_GS_RIGHT,
                    Trackdata\Entity::FOOTSTRIKE_TYPE_LEFT,
                    Trackdata\Entity::FOOTSTRIKE_TYPE_RIGHT,
                    Trackdata\Entity::PRONATION_EXCURSION_LEFT,
                    Trackdata\Entity::PRONATION_EXCURSION_RIGHT,
                ]
            );
        } catch (\InvalidArgumentException) {
            return;
        }

        $this->completeStandardAverageValuesFromAverages($averages);
        $this->completeRunningDynamicsAverageValuesFromAverages($averages);
        $this->completeRunScribeDataAverageValuesFromAverages($averages);

        if ($rounds->hasInactiveRounds()) {
            $this->AvgHeartRateActive = new ActiveRoundCalculator($data, $rounds)->calcAvgHeartRate() ?? $this->AvgHeartRateActive;
        } else {
            $this->AvgHeartRateActive = $this->AvgHeartRate;
        }
    }

    private function completeStandardAverageValuesFromAverages(TrackdataAverages $averages): void
    {
        $this->AvgPower ??= $averages->average(Trackdata\Entity::POWER);

        $this->AvgHeartRate ??= $averages->average(Trackdata\Entity::HEARTRATE);

        $this->AvgCadence ??= $averages->average(Trackdata\Entity::CADENCE);
    }

    private function completeRunningDynamicsAverageValuesFromAverages(TrackdataAverages $averages): void
    {
        $this->AvgGroundContactTime ??= $averages->average(Trackdata\Entity::GROUNDCONTACT);

        $this->AvgVerticalOscillation ??= $averages->average(Trackdata\Entity::VERTICAL_OSCILLATION);

        $this->AvgGroundContactBalance ??= $averages->average(Trackdata\Entity::GROUNDCONTACT_BALANCE);
    }

    private function completeRunScribeDataAverageValuesFromAverages(TrackdataAverages $averages): void
    {
        $this->AvgImpactGsLeft ??= $averages->average(Trackdata\Entity::IMPACT_GS_LEFT);

        $this->AvgImpactGsRight ??= $averages->average(Trackdata\Entity::IMPACT_GS_RIGHT);

        $this->AvgBrakingGsLeft ??= $averages->average(Trackdata\Entity::BRAKING_GS_LEFT);

        $this->AvgBrakingGsRight ??= $averages->average(Trackdata\Entity::BRAKING_GS_RIGHT);

        $this->AvgFootstrikeTypeLeft ??= $averages->average(Trackdata\Entity::FOOTSTRIKE_TYPE_LEFT);

        $this->AvgFootstrikeTypeRight ??= $averages->average(Trackdata\Entity::FOOTSTRIKE_TYPE_RIGHT);

        $this->AvgPronationExcursionLeft ??= $averages->average(Trackdata\Entity::PRONATION_EXCURSION_LEFT);

        $this->AvgPronationExcursionRight ??= $averages->average(Trackdata\Entity::PRONATION_EXCURSION_RIGHT);
    }

    public function completeFromPauses(PauseCollection $pauses): void
    {
        if ($this->ElapsedTime === null && $this->Duration !== null) {
            $this->ElapsedTime = $this->Duration + $pauses->getTotalDuration();
        }
    }

    public function completeFromRounds(RoundCollection $rounds): void
    {
        if (! $rounds->isEmpty()) {
            $this->Duration ??= $rounds->getTotalDuration();
            $this->Distance ??= $rounds->getTotalDistance();
        }
    }
}
