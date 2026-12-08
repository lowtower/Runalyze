<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Bridge\Activity\Calculation;

use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\PowerCalculator;
use Runalyze\Bundle\CoreBundle\Entity\Route;
use Runalyze\Bundle\CoreBundle\Entity\Sport;
use Runalyze\Bundle\CoreBundle\Entity\Trackdata;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Profile\Sport\SportProfile;
use Runalyze\Translation\TranslatorRegistry;

final class PowerCalculatorTest extends \PHPUnit\Framework\TestCase
{
    protected PowerCalculator $Calculator;

    protected Training $Activity;

    protected function setUp(): void
    {
        $this->Activity = new Training();
        $this->Activity->setSport(new Sport());

        $this->Calculator = new PowerCalculator(new \Runalyze\Tests\Fake\FakeTranslator());
    }

    /**
     * @param list<float>|null $distance
     * @param list<int>|null $elevation
     */
    protected function setDataToActivity(?array $distance = null, ?array $elevation = null): void
    {
        $this->Activity->getSport()
            ->setInternalSportId(SportProfile::CYCLING);

        if ($elevation !== null) {
            $this->Activity->setRoute(new Route());
            $this->Activity->getRoute()
                ->setElevationsCorrected($elevation);
        }

        if ($distance !== null) {
            $this->Activity->setTrackdata(new Trackdata());
            $this->Activity->getTrackdata()
                ->setDistance($distance);
            $this->Activity->getTrackdata()
                ->setTime(array_map(fn (float $v): float => 300.0 * $v, $distance));
        }
    }

    public function testEmptyActivity(): void
    {
        $this->Calculator->calculateFor($this->Activity);

        $this->assertNull($this->Activity->getPower());
        $this->assertNull($this->Activity->isPowerCalculated());
    }

    public function testActivityWithoutElevation(): void
    {
        $this->setDataToActivity([0.1, 0.2, 0.3, 0.4, 0.5]);

        $this->Calculator->calculateFor($this->Activity);

        $this->assertNull($this->Activity->getPower());
        $this->assertNull($this->Activity->isPowerCalculated());
        $this->assertNull($this->Activity->getTrackdata()->getPower());
    }

    public function testActivityWithWrongSport(): void
    {
        $this->setDataToActivity([0.1, 0.2, 0.3, 0.4, 0.5], [100, 110, 120, 110, 100]);
        $this->Activity->getSport()
            ->setInternalSportId(SportProfile::HIKING);

        $this->Calculator->calculateFor($this->Activity);

        $this->assertNull($this->Activity->getPower());
        $this->assertNull($this->Activity->isPowerCalculated());
        $this->assertNull($this->Activity->getTrackdata()->getPower());
    }

    public function testThatPowerDataFromDeviceIsNotOverridden(): void
    {
        $this->setDataToActivity([0.1, 0.2, 0.3, 0.4, 0.5], [100, 110, 120, 110, 100]);
        $this->Activity->setPowerCalculated(false);
        $this->Activity->getTrackdata()
            ->setPower([42, 42, 42, 42, 42]);
        $this->Activity->setPower(314);

        $this->Calculator->calculateFor($this->Activity);

        $this->assertFalse($this->Activity->isPowerCalculated());
        $this->assertSame(314, $this->Activity->getPower());
        $this->assertEquals([42, 42, 42, 42, 42], $this->Activity->getTrackdata()->getPower());
    }

    public function testSimpleExample(): void
    {
        $property = new ReflectionProperty(TranslatorRegistry::class, 'translator');
        $originalTranslator = $property->getValue();
        $property->setValue(null, null);

        try {
            $calculator = new PowerCalculator();

            $this->setDataToActivity([0.1, 0.2, 0.3, 0.4, 0.5], [100, 110, 120, 110, 100]);

            $calculator->calculateFor($this->Activity);

            $this->assertGreaterThan(0, $this->Activity->getPower());
            $this->assertTrue($this->Activity->isPowerCalculated());
            $this->assertCount(5, $this->Activity->getTrackdata()->getPower());
            $this->assertFalse(TranslatorRegistry::has());
        } finally {
            $property->setValue(null, $originalTranslator);
        }
    }
}
