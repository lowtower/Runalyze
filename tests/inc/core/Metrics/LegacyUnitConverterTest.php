<?php

declare(strict_types=1);

namespace Runalyze\Tests\Metrics;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\EnergyUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\HeartRateUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\TemperatureUnit as TemperatureUnitParameter;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\WeightUnit;
use Runalyze\Metrics\Energy\Unit\Kilocalories;
use Runalyze\Metrics\Energy\Unit\Kilojoules;
use Runalyze\Metrics\HeartRate\Unit\BeatsPerMinute;
use Runalyze\Metrics\HeartRate\Unit\PercentMaximum;
use Runalyze\Metrics\HeartRate\Unit\PercentReserve;
use Runalyze\Metrics\LegacyUnitConverter;
use Runalyze\Metrics\Temperature\Unit\Celsius;
use Runalyze\Metrics\Temperature\Unit\Fahrenheit;
use Runalyze\Metrics\Weight\Unit\Kilogram;
use Runalyze\Metrics\Weight\Unit\Pounds;
use Runalyze\Metrics\Weight\Unit\Stones;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class LegacyUnitConverterTest extends \PHPUnit\Framework\TestCase
{
    protected LegacyUnitConverter $converter;

    protected function setUp(): void
    {
        $this->converter = new LegacyUnitConverter();
    }

    public function testEnergyUnits(): void
    {
        $this->assertInstanceOf(Kilocalories::class, $this->converter->getEnergyUnit(EnergyUnit::KCAL));
        $this->assertInstanceOf(Kilojoules::class, $this->converter->getEnergyUnit(EnergyUnit::KJ));
        $this->assertInstanceOf(Kilocalories::class, $this->converter->getEnergyUnit('unknown legacy value'));
    }

    public function testHeartRateUnits(): void
    {
        $this->assertInstanceOf(BeatsPerMinute::class, $this->converter->getHeartRateUnit(HeartRateUnit::BPM, 200, 60));
        $this->assertInstanceOf(PercentMaximum::class, $this->converter->getHeartRateUnit(HeartRateUnit::HRMAX, 200, 60));
        $this->assertInstanceOf(PercentReserve::class, $this->converter->getHeartRateUnit(HeartRateUnit::HRRESERVE, 200, 60));
        $this->assertInstanceOf(BeatsPerMinute::class, $this->converter->getHeartRateUnit('unknown legacy value', 200, 60));
    }

    public function testTemperatureUnits(): void
    {
        $this->assertInstanceOf(Celsius::class, $this->converter->getTemperatureUnit(TemperatureUnitParameter::CELSIUS));
        $this->assertInstanceOf(Fahrenheit::class, $this->converter->getTemperatureUnit(TemperatureUnitParameter::FAHRENHEIT));
        $this->assertInstanceOf(Celsius::class, $this->converter->getTemperatureUnit('unknown legacy value'));
    }

    public function testWeightUnits(): void
    {
        $this->assertInstanceOf(Kilogram::class, $this->converter->getWeightUnit(WeightUnit::KG));
        $this->assertInstanceOf(Pounds::class, $this->converter->getWeightUnit(WeightUnit::POUNDS));
        $this->assertInstanceOf(Stones::class, $this->converter->getWeightUnit(WeightUnit::STONES));
        $this->assertInstanceOf(Kilogram::class, $this->converter->getWeightUnit('unknown legacy value'));
    }
}
