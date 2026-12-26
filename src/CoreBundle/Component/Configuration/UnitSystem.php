<?php

namespace Runalyze\Bundle\CoreBundle\Component\Configuration;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\HeartRateUnit as HeartRateUnitParameter;
use Runalyze\Bundle\CoreBundle\Component\Unit\DistanceUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\EnergyUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\HeartRateUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\LinearUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\TemperatureUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\WeightUnit;
use Runalyze\Bundle\CoreBundle\Entity\Sport;

class UnitSystem
{
    protected PaceUnit $PaceUnit;

    public function __construct(
        protected RunalyzeConfigurationList $Configuration
    ) {
        $this->PaceUnit = PaceUnit::KilometerPerHour;
    }

    public function setPaceUnitFromSport(Sport $sport): void
    {
        $this->PaceUnit = $sport->getSpeedUnit();
    }

    public function setPaceUnit(PaceUnit $paceUnit): void
    {
        $this->PaceUnit = $paceUnit;
    }

    public function getPaceUnit(?Sport $sport = null): PaceUnit
    {
        if ($sport instanceof Sport) {
            return $sport->getSpeedUnit();
        }

        return $this->PaceUnit;
    }

    public function getCadenceUnit(): LinearUnit
    {
        return new LinearUnit('rpm');
    }

    public function getDistanceUnit(): DistanceUnit
    {
        if ($this->Configuration->get('general.DISTANCE_UNIT_SYSTEM') === DistanceUnitSystem::IMPERIAL) {
            return DistanceUnit::Miles;
        }

        return DistanceUnit::Kilometer;
    }

    public function getElevationUnit(): DistanceUnit
    {
        if ($this->Configuration->get('general.DISTANCE_UNIT_SYSTEM') === DistanceUnitSystem::IMPERIAL) {
            return DistanceUnit::Feet;
        }

        return DistanceUnit::Meter;
    }

    public function getStrideLengthUnit(): DistanceUnit
    {
        return $this->getElevationUnit();
    }

    public function getEnergyUnit(): EnergyUnit
    {
        return EnergyUnit::tryFrom($this->Configuration->get('general.ENERGY_UNIT')) ?? EnergyUnit::Kilocalories;
    }

    /**
     * @param int|null $maximalHeartRate [bpm]
     * @param int|null $restingHeartRate [bpm]
     */
    public function getHeartRateUnit(?int $maximalHeartRate = null, ?int $restingHeartRate = null): HeartRateUnit
    {
        return match ($this->Configuration->get('general.HEART_RATE_UNIT')) {
            HeartRateUnitParameter::HRMAX => $this->getHeartRateUnitPercentMaximum($maximalHeartRate),
            HeartRateUnitParameter::HRRESERVE => HeartRateUnit::percentReserve(
                $maximalHeartRate ?: $this->Configuration->getMaximalHeartRate(),
                $restingHeartRate ?: $this->Configuration->getRestingHeartRate()
            ),
            default => HeartRateUnit::beatsPerMinute(),
        };
    }

    /**
     * @param null|int $maximalHeartRate [bpm]
     */
    public function getHeartRateUnitPercentMaximum(?int $maximalHeartRate = null): HeartRateUnit
    {
        return HeartRateUnit::percentMaximum($maximalHeartRate ?: $this->Configuration->getMaximalHeartRate());
    }

    public function getTemperatureUnit(): TemperatureUnit
    {
        return TemperatureUnit::tryFrom($this->Configuration->get('general.TEMPERATURE_UNIT')) ?? TemperatureUnit::Celsius;
    }

    public function getWindSpeedUnit(): PaceUnit
    {
        if ($this->Configuration->get('general.DISTANCE_UNIT_SYSTEM') === DistanceUnitSystem::IMPERIAL) {
            return PaceUnit::MilesPerHour;
        }

        return PaceUnit::KilometerPerHour;
    }

    public function getWeightUnit(): WeightUnit
    {
        return WeightUnit::tryFrom($this->Configuration->get('general.WEIGHT_UNIT')) ?? WeightUnit::Kilogram;
    }

    public function getVO2maxUnit(?float $correctionFactor = null): LinearUnit
    {
        return new LinearUnit('', $correctionFactor ?: $this->Configuration->getVO2maxCorrectionFactor(), 2);
    }
}
