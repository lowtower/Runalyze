<?php

declare(strict_types=1);

namespace Runalyze\Data\Weather;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Tests\Fake\FakeTranslator;

final class WindSpeedTest extends \PHPUnit\Framework\TestCase
{
    public function testIsUnknown(): void
    {
        $WindSpeed = new WindSpeed();

        $this->assertTrue($WindSpeed->isUnknown());
        $this->assertEquals(null, $WindSpeed->value());
    }

    public function testMetric(): void
    {
        $WindSpeed = new WindSpeed(30);
        $this->assertEquals(30, $WindSpeed->value());
        $this->assertSame('km/h', $WindSpeed->unit());
        $this->assertFalse($WindSpeed->isUnknown());
    }

    public function testImperial(): void
    {
        $WindSpeed = new WindSpeed();
        $WindSpeed->setMilesPerHour(30);
        $this->assertEqualsWithDelta(48.28, $WindSpeed->value(), 0.01);
        $this->assertEqualsWithDelta(30, $WindSpeed->inMilesPerHour(), 0.01);
        $this->assertFalse($WindSpeed->isUnknown());
    }

    public function testString(): void
    {
        $WindSpeed = new WindSpeed();

        $this->assertSame('', $WindSpeed->string(false));
        $this->assertSame('', $WindSpeed->string(true));
        $this->assertEquals('12.5', $WindSpeed->setKilometerPerHour(12.49)->string(false, 1));
        $this->assertSame('12&nbsp;km/h', $WindSpeed->string(true));
    }

    public function testLabel(): void
    {
        $WindSpeed = new WindSpeed();

        $this->assertSame('Wind Speed', $WindSpeed->label());
    }

    public function testMetricUnit(): void
    {
        $WindSpeed = new WindSpeed(null, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC));
        $WindSpeed->setInPreferredUnit(37);

        $this->assertEquals(37, $WindSpeed->value());
        $this->assertEquals(37, $WindSpeed->valueInPreferredUnit());
        $this->assertSame('37&nbsp;km/h', $WindSpeed->string());
    }

    public function testImperialUnit(): void
    {
        $WindSpeed = new WindSpeed(null, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::IMPERIAL));
        $WindSpeed->setInPreferredUnit(37);

        $this->assertNotEquals(37, $WindSpeed->value());
        $this->assertEquals(37, $WindSpeed->valueInPreferredUnit());
        $this->assertSame('37&nbsp;mph', $WindSpeed->string());
    }
}
