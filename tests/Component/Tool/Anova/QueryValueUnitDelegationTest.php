<?php

declare(strict_types=1);

namespace App\Tests\Component\Tool\Anova;

use App\Component\Configuration\UnitSystem;
use App\Component\Tool\Anova\QueryValue\HeartRateAverage;
use App\Component\Tool\Anova\QueryValue\HeartRateMaximum;
use App\Component\Tool\Anova\QueryValue\Pace;
use App\Component\Tool\Anova\QueryValue\Vo2max;
use App\Component\Tool\Anova\QueryValue\Vo2maxWithElevation;
use App\Component\Tool\Anova\QueryValue\WeatherTemperature;
use App\Component\Tool\Anova\QueryValue\WeatherWindSpeed;
use App\Component\Unit\HeartRateUnit;
use App\Component\Unit\LinearUnit;
use App\Component\Unit\PaceUnit;
use App\Component\Unit\TemperatureUnit;
use PHPUnit\Framework\TestCase;

final class QueryValueUnitDelegationTest extends TestCase
{
    public function testWeatherWindSpeedDelegatesToUnitSystemsWindSpeedUnit(): void
    {
        $expectedUnit = PaceUnit::MilesPerHour;

        $unitSystem = $this->createMock(UnitSystem::class);
        $unitSystem->expects($this->once())
            ->method('getWindSpeedUnit')
            ->willReturn($expectedUnit);

        $result = new WeatherWindSpeed()->getValueUnit($unitSystem);

        $this->assertSame($expectedUnit, $result);
    }

    public function testHeartRateMaximumDelegatesToUnitSystemsHeartRateUnit(): void
    {
        $expectedUnit = HeartRateUnit::percentMaximum(200);

        $unitSystem = $this->createMock(UnitSystem::class);
        $unitSystem->expects($this->once())
            ->method('getHeartRateUnit')
            ->willReturn($expectedUnit);

        $result = new HeartRateMaximum()->getValueUnit($unitSystem);

        $this->assertSame($expectedUnit, $result);
    }

    public function testHeartRateAverageDelegatesToUnitSystemsHeartRateUnit(): void
    {
        $expectedUnit = HeartRateUnit::percentMaximum(200);

        $unitSystem = $this->createMock(UnitSystem::class);
        $unitSystem->expects($this->once())
            ->method('getHeartRateUnit')
            ->willReturn($expectedUnit);

        $result = new HeartRateAverage()->getValueUnit($unitSystem);

        $this->assertSame($expectedUnit, $result);
    }

    public function testWeatherTemperatureDelegatesToUnitSystemsTemperatureUnit(): void
    {
        $expectedUnit = TemperatureUnit::Fahrenheit;

        $unitSystem = $this->createMock(UnitSystem::class);
        $unitSystem->expects($this->once())
            ->method('getTemperatureUnit')
            ->willReturn($expectedUnit);

        $result = new WeatherTemperature()->getValueUnit($unitSystem);

        $this->assertSame($expectedUnit, $result);
    }

    public function testPaceDelegatesToUnitSystemsPaceUnit(): void
    {
        $expectedUnit = PaceUnit::MilesPerHour;

        $unitSystem = $this->createMock(UnitSystem::class);
        $unitSystem->expects($this->once())
            ->method('getPaceUnit')
            ->willReturn($expectedUnit);

        $result = new Pace()->getValueUnit($unitSystem);

        $this->assertSame($expectedUnit, $result);
    }

    public function testVo2maxDelegatesToUnitSystemsVO2maxUnit(): void
    {
        $expectedUnit = new LinearUnit('', 0.9, 2);

        $unitSystem = $this->createMock(UnitSystem::class);
        $unitSystem->expects($this->once())
            ->method('getVO2maxUnit')
            ->willReturn($expectedUnit);

        $result = new Vo2max()->getValueUnit($unitSystem);

        $this->assertSame($expectedUnit, $result);
    }

    public function testVo2maxWithElevationInheritsVo2maxsUnitDelegation(): void
    {
        $expectedUnit = new LinearUnit('', 0.9, 2);

        $unitSystem = $this->createMock(UnitSystem::class);
        $unitSystem->expects($this->once())
            ->method('getVO2maxUnit')
            ->willReturn($expectedUnit);

        $result = new Vo2maxWithElevation()->getValueUnit($unitSystem);

        $this->assertSame($expectedUnit, $result);
    }
}
