<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Weather;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WindSpeed;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class WindSpeedTest extends TestCase
{
    public function testIsUnknown(): void
    {
        $WindSpeed = new WindSpeed(new FakeTranslator());

        $this->assertTrue($WindSpeed->isUnknown());
        $this->assertEquals(null, $WindSpeed->value());
    }

    public function testMetric(): void
    {
        $WindSpeed = new WindSpeed(new FakeTranslator(), 30);
        $this->assertEquals(30, $WindSpeed->value());
        $this->assertSame('km/h', $WindSpeed->unit());
        $this->assertFalse($WindSpeed->isUnknown());
    }

    public function testImperial(): void
    {
        $WindSpeed = new WindSpeed(new FakeTranslator());
        $WindSpeed->setMilesPerHour(30);
        $this->assertEqualsWithDelta(48.28, $WindSpeed->value(), 0.01);
        $this->assertEqualsWithDelta(30, $WindSpeed->inMilesPerHour(), 0.01);
        $this->assertFalse($WindSpeed->isUnknown());
    }

    public function testString(): void
    {
        $WindSpeed = new WindSpeed(new FakeTranslator());

        $this->assertSame('', $WindSpeed->string(false));
        $this->assertSame('', $WindSpeed->string(true));
        $this->assertEquals('12.5', $WindSpeed->setKilometerPerHour(12.49)->string(false, 1));
        $this->assertSame("12\u{A0}km/h", $WindSpeed->string(true));
    }

    public function testLabel(): void
    {
        $WindSpeed = new WindSpeed(new FakeTranslator());

        $this->assertSame('Wind Speed', $WindSpeed->label());
    }

    public function testMetricUnit(): void
    {
        $WindSpeed = new WindSpeed(new FakeTranslator(), null, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::METRIC));
        $WindSpeed->setInPreferredUnit(37);

        $this->assertEquals(37, $WindSpeed->value());
        $this->assertEquals(37, $WindSpeed->valueInPreferredUnit());
        $this->assertSame("37\u{A0}km/h", $WindSpeed->string());
    }

    public function testImperialUnit(): void
    {
        $WindSpeed = new WindSpeed(new FakeTranslator(), null, new DistanceUnitSystem(new FakeTranslator(), DistanceUnitSystem::IMPERIAL));
        $WindSpeed->setInPreferredUnit(37);

        $this->assertNotEquals(37, $WindSpeed->value());
        $this->assertEquals(37, $WindSpeed->valueInPreferredUnit());
        $this->assertSame("37\u{A0}mph", $WindSpeed->string());
    }

    public function testMissingWindSpeedRemainsUnknownAcrossUnitConversions(): void
    {
        $translator = new FakeTranslator();
        $wind = new WindSpeed($translator, 10, new DistanceUnitSystem($translator, DistanceUnitSystem::IMPERIAL));
        $wind->setInPreferredUnit(null);

        $this->assertNull($wind->valueInPreferredUnit());
        $this->assertSame('', $wind->string());

        $wind->setMeterPerSecond(0);
        $this->assertSame(0.0, $wind->inMilesPerHour());

        $wind->setMeterPerSecond(null);
        $this->assertTrue($wind->isUnknown());
        $this->assertNull($wind->inMilesPerHour());
    }
}
