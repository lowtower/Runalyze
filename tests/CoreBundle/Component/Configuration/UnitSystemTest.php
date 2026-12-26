<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\EnergyUnit as EnergyUnitParameter;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\HeartRateUnit as HeartRateUnitParameter;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\TemperatureUnit as TemperatureUnitParameter;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\WeightUnit as WeightUnitParameter;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Configuration\UnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Unit\DistanceUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\EnergyUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\HeartRateUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\TemperatureUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\WeightUnit;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Tests\Fake\FakeTranslator;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class UnitSystemTest extends \PHPUnit\Framework\TestCase
{
    public function testDefaultUnits(): void
    {
        $unitSystem = new UnitSystem(new RunalyzeConfigurationList(new FakeTranslator()));

        $this->assertSame(DistanceUnit::Kilometer, $unitSystem->getDistanceUnit());
        $this->assertSame(EnergyUnit::Kilocalories, $unitSystem->getEnergyUnit());
        $this->assertEquals(HeartRateUnit::percentMaximum(200), $unitSystem->getHeartRateUnit());
        $this->assertSame(PaceUnit::KilometerPerHour, $unitSystem->getPaceUnit());
        $this->assertSame(TemperatureUnit::Celsius, $unitSystem->getTemperatureUnit());
        $this->assertSame(WeightUnit::Kilogram, $unitSystem->getWeightUnit());
    }

    public function testUnitsFollowAccountSettings(): void
    {
        $configuration = new RunalyzeConfigurationList(new FakeTranslator(), [
            'general.ENERGY_UNIT' => EnergyUnitParameter::KJ,
            'general.HEART_RATE_UNIT' => HeartRateUnitParameter::HRRESERVE,
            'general.TEMPERATURE_UNIT' => TemperatureUnitParameter::FAHRENHEIT,
            'general.WEIGHT_UNIT' => WeightUnitParameter::POUNDS,
        ]);
        $units = $configuration->getUnitSystem();
        $initialWeightUnit = $units->getWeightUnit();

        $this->assertSame(EnergyUnit::Kilojoules, $units->getEnergyUnit());
        $this->assertEquals(HeartRateUnit::percentReserve(200, 60), $units->getHeartRateUnit());
        $this->assertEquals(HeartRateUnit::percentReserve(185, 45), $units->getHeartRateUnit(185, 45));
        $this->assertSame(TemperatureUnit::Fahrenheit, $units->getTemperatureUnit());

        $configuration->set('general.WEIGHT_UNIT', WeightUnitParameter::STONES);
        $configuration->set('general.HEART_RATE_UNIT', HeartRateUnitParameter::BPM);
        $updatedWeightUnit = $units->getWeightUnit();

        $this->assertSame(WeightUnit::Pounds, $initialWeightUnit);
        $this->assertSame(WeightUnit::Stones, $updatedWeightUnit);
        $this->assertEquals(HeartRateUnit::beatsPerMinute(), $units->getHeartRateUnit());
    }

    public function testUnknownUnitSettingsUseFallbackUnits(): void
    {
        $configuration = new RunalyzeConfigurationList(new FakeTranslator(), [
            'general.ENERGY_UNIT' => 'unknown',
            'general.HEART_RATE_UNIT' => 'unknown',
            'general.TEMPERATURE_UNIT' => 'unknown',
            'general.WEIGHT_UNIT' => 'unknown',
        ]);
        $units = $configuration->getUnitSystem();

        $this->assertSame(EnergyUnit::Kilocalories, $units->getEnergyUnit());
        $this->assertEquals(HeartRateUnit::beatsPerMinute(), $units->getHeartRateUnit());
        $this->assertSame(TemperatureUnit::Celsius, $units->getTemperatureUnit());
        $this->assertSame(WeightUnit::Kilogram, $units->getWeightUnit());
    }

    public function testThatPaceUnitCanBeSet(): void
    {
        $unitSystem = new UnitSystem(new RunalyzeConfigurationList(new FakeTranslator()));
        $unitSystem->setPaceUnit(PaceUnit::SecondsPer500y);

        $this->assertSame(PaceUnit::SecondsPer500y, $unitSystem->getPaceUnit());
    }

    public function testThatPaceUnitCanBeSetFromSport(): void
    {
        $sport = new Sport();
        $sport->setSpeed(PaceUnit::SecondsPerMile->value);

        $unitSystem = new UnitSystem(new RunalyzeConfigurationList(new FakeTranslator()));
        $unitSystem->setPaceUnitFromSport($sport);

        $this->assertSame(PaceUnit::SecondsPerMile, $unitSystem->getPaceUnit());
    }
}
