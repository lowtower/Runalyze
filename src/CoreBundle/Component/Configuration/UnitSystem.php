<?php

namespace Runalyze\Bundle\CoreBundle\Component\Configuration;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\EnergyUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\HeartRateUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\TemperatureUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\WeightUnit;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Metrics\Cadence\Unit\RoundsPerMinute;
use Runalyze\Metrics\Common\Unit\Factorial;
use Runalyze\Metrics\Distance;
use Runalyze\Metrics\Energy\Unit\AbstractEnergyUnit;
use Runalyze\Metrics\Energy\Unit\Kilocalories;
use Runalyze\Metrics\Energy\Unit\Kilojoules;
use Runalyze\Metrics\HeartRate\Unit\AbstractHeartRateUnit;
use Runalyze\Metrics\HeartRate\Unit\BeatsPerMinute;
use Runalyze\Metrics\HeartRate\Unit\PercentMaximum;
use Runalyze\Metrics\HeartRate\Unit\PercentReserve;
use Runalyze\Metrics\Temperature\Unit\AbstractTemperatureUnit;
use Runalyze\Metrics\Temperature\Unit\Celsius;
use Runalyze\Metrics\Temperature\Unit\Fahrenheit;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceInDecimalFormatUnit;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceUnit;
use Runalyze\Metrics\Velocity\Unit\KilometerPerHour;
use Runalyze\Metrics\Velocity\Unit\MilesPerHour;
use Runalyze\Metrics\Weight\Unit\AbstractWeightUnit;
use Runalyze\Metrics\Weight\Unit\Kilogram;
use Runalyze\Metrics\Weight\Unit\Pounds;
use Runalyze\Metrics\Weight\Unit\Stones;

class UnitSystem
{
    protected AbstractPaceUnit $PaceUnit;

    public function __construct(
        protected RunalyzeConfigurationList $Configuration
    ) {
        $this->PaceUnit = new KilometerPerHour();
    }

    public function setPaceUnitFromSport(Sport $sport): void
    {
        $this->PaceUnit = $sport->getSpeedUnit();
    }

    public function setPaceUnit(AbstractPaceUnit $paceUnit): void
    {
        $this->PaceUnit = $paceUnit;
    }

    public function getPaceUnit(?Sport $sport = null): AbstractPaceUnit
    {
        if ($sport instanceof Sport) {
            return $sport->getSpeedUnit();
        }

        return $this->PaceUnit;
    }

    public function getCadenceUnit(): RoundsPerMinute
    {
        return new RoundsPerMinute();
    }

    public function getDistanceUnit(): Distance\Unit\AbstractDistanceUnit
    {
        if ($this->Configuration->get('general.DISTANCE_UNIT_SYSTEM') === DistanceUnitSystem::IMPERIAL) {
            return new Distance\Unit\Miles();
        }

        return new Distance\Unit\Kilometer();
    }

    public function getElevationUnit(): Distance\Unit\AbstractDistanceUnit
    {
        if ($this->Configuration->get('general.DISTANCE_UNIT_SYSTEM') === DistanceUnitSystem::IMPERIAL) {
            return new Distance\Unit\Feet();
        }

        return new Distance\Unit\Meter();
    }

    public function getStrideLengthUnit(): Distance\Unit\AbstractDistanceUnit
    {
        return $this->getElevationUnit();
    }

    public function getEnergyUnit(): AbstractEnergyUnit
    {
        return $this->Configuration->get('general.ENERGY_UNIT') === EnergyUnit::KJ
            ? new Kilojoules()
            : new Kilocalories();
    }

    /**
     * @param int|null $maximalHeartRate [bpm]
     * @param int|null $restingHeartRate [bpm]
     */
    public function getHeartRateUnit(?int $maximalHeartRate = null, ?int $restingHeartRate = null): AbstractHeartRateUnit
    {
        return match ($this->Configuration->get('general.HEART_RATE_UNIT')) {
            HeartRateUnit::HRMAX => $this->getHeartRateUnitPercentMaximum($maximalHeartRate),
            HeartRateUnit::HRRESERVE => new PercentReserve(
                $maximalHeartRate ?: $this->Configuration->getMaximalHeartRate(),
                $restingHeartRate ?: $this->Configuration->getRestingHeartRate()
            ),
            default => new BeatsPerMinute(),
        };
    }

    /**
     * @param null|int $maximalHeartRate [bpm]
     */
    public function getHeartRateUnitPercentMaximum(?int $maximalHeartRate = null): PercentMaximum
    {
        return new PercentMaximum($maximalHeartRate ?: $this->Configuration->getMaximalHeartRate());
    }

    public function getTemperatureUnit(): AbstractTemperatureUnit
    {
        return $this->Configuration->get('general.TEMPERATURE_UNIT') === TemperatureUnit::FAHRENHEIT
            ? new Fahrenheit()
            : new Celsius();
    }

    public function getWindSpeedUnit(): AbstractPaceInDecimalFormatUnit
    {
        if ($this->Configuration->get('general.DISTANCE_UNIT_SYSTEM') === DistanceUnitSystem::IMPERIAL) {
            return new MilesPerHour();
        }

        return new KilometerPerHour();
    }

    public function getWeightUnit(): AbstractWeightUnit
    {
        return match ($this->Configuration->get('general.WEIGHT_UNIT')) {
            WeightUnit::POUNDS => new Pounds(),
            WeightUnit::STONES => new Stones(),
            default => new Kilogram(),
        };
    }

    public function getVO2maxUnit(?float $correctionFactor = null): Factorial
    {
        return new Factorial('', $correctionFactor ?: $this->Configuration->getVO2maxCorrectionFactor(), 2);
    }
}
