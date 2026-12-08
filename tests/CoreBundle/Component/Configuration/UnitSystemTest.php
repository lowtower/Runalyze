<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration;

use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Configuration\UnitSystem;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Metrics\Distance\Unit\Kilometer;
use Runalyze\Metrics\Energy\Unit\Kilocalories;
use Runalyze\Metrics\HeartRate\Unit\PercentMaximum;
use Runalyze\Metrics\Temperature\Unit\Celsius;
use Runalyze\Metrics\Velocity\Unit\KilometerPerHour;
use Runalyze\Metrics\Velocity\Unit\PaceEnum;
use Runalyze\Metrics\Velocity\Unit\SecondsPer500y;
use Runalyze\Metrics\Velocity\Unit\SecondsPerMile;
use Runalyze\Metrics\Weight\Unit\Kilogram;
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
