<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\EnergyUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\HeartRateUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\TemperatureUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\WeightUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Configuration\UnitSystem;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Metrics\Distance\Unit\Kilometer;
use Runalyze\Metrics\Energy\Unit\Kilocalories;
use Runalyze\Metrics\Energy\Unit\Kilojoules;
use Runalyze\Metrics\HeartRate\Unit\BeatsPerMinute;
use Runalyze\Metrics\HeartRate\Unit\PercentMaximum;
use Runalyze\Metrics\HeartRate\Unit\PercentReserve;
use Runalyze\Metrics\Temperature\Unit\Celsius;
use Runalyze\Metrics\Temperature\Unit\Fahrenheit;
use Runalyze\Metrics\Velocity\Unit\KilometerPerHour;
use Runalyze\Metrics\Velocity\Unit\PaceEnum;
use Runalyze\Metrics\Velocity\Unit\SecondsPer500y;
use Runalyze\Metrics\Velocity\Unit\SecondsPerMile;
use Runalyze\Metrics\Weight\Unit\Kilogram;
use Runalyze\Metrics\Weight\Unit\Pounds;
use Runalyze\Metrics\Weight\Unit\Stones;
use Runalyze\Tests\Fake\FakeTranslator;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class UnitSystemTest extends \PHPUnit\Framework\TestCase
{
    public function testDefaultUnits(): void
    {
        $unitSystem = new UnitSystem(new RunalyzeConfigurationList(new FakeTranslator()));

        $this->assertInstanceOf(Kilometer::class, $unitSystem->getDistanceUnit());
        $this->assertInstanceOf(Kilocalories::class, $unitSystem->getEnergyUnit());
        $this->assertInstanceOf(PercentMaximum::class, $unitSystem->getHeartRateUnit());
        $this->assertInstanceOf(KilometerPerHour::class, $unitSystem->getPaceUnit());
        $this->assertInstanceOf(Celsius::class, $unitSystem->getTemperatureUnit());
        $this->assertInstanceOf(Kilogram::class, $unitSystem->getWeightUnit());
    }

    public function testUnitsFollowAccountSettings(): void
    {
        $configuration = new RunalyzeConfigurationList(new FakeTranslator(), [
            'general.ENERGY_UNIT' => EnergyUnit::KJ,
            'general.HEART_RATE_UNIT' => HeartRateUnit::HRRESERVE,
            'general.TEMPERATURE_UNIT' => TemperatureUnit::FAHRENHEIT,
            'general.WEIGHT_UNIT' => WeightUnit::POUNDS,
        ]);
        $units = $configuration->getUnitSystem();
        $initialWeightUnit = $units->getWeightUnit();

        $this->assertInstanceOf(Kilojoules::class, $units->getEnergyUnit());
        $this->assertEquals(new PercentReserve(200, 60), $units->getHeartRateUnit());
        $this->assertEquals(new PercentReserve(185, 45), $units->getHeartRateUnit(185, 45));
        $this->assertInstanceOf(Fahrenheit::class, $units->getTemperatureUnit());

        $configuration->set('general.WEIGHT_UNIT', WeightUnit::STONES);
        $configuration->set('general.HEART_RATE_UNIT', HeartRateUnit::BPM);
        $updatedWeightUnit = $units->getWeightUnit();

        $this->assertInstanceOf(Pounds::class, $initialWeightUnit);
        $this->assertInstanceOf(Stones::class, $updatedWeightUnit);
        $this->assertInstanceOf(BeatsPerMinute::class, $units->getHeartRateUnit());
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

        $this->assertInstanceOf(Kilocalories::class, $units->getEnergyUnit());
        $this->assertInstanceOf(BeatsPerMinute::class, $units->getHeartRateUnit());
        $this->assertInstanceOf(Celsius::class, $units->getTemperatureUnit());
        $this->assertInstanceOf(Kilogram::class, $units->getWeightUnit());
    }

    public function testThatPaceUnitCanBeSet(): void
    {
        $unitSystem = new UnitSystem(new RunalyzeConfigurationList(new FakeTranslator()));
        $unitSystem->setPaceUnit(new SecondsPer500y());

        $this->assertInstanceOf(SecondsPer500y::class, $unitSystem->getPaceUnit());
    }

    public function testThatPaceUnitCanBeSetFromSport(): void
    {
        $sport = new Sport();
        $sport->setSpeed(PaceEnum::SECONDS_PER_MILE);

        $unitSystem = new UnitSystem(new RunalyzeConfigurationList(new FakeTranslator()));
        $unitSystem->setPaceUnitFromSport($sport);

        $this->assertInstanceOf(SecondsPerMile::class, $unitSystem->getPaceUnit());
    }
}
