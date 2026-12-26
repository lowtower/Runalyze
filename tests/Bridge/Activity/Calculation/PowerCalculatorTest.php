<?php

declare(strict_types=1);

namespace App\Tests\Bridge\Activity\Calculation;

use App\Bridge\Activity\Calculation\PowerCalculator;
use App\Component\Sport\InternalSport;
use App\Entity\Route;
use App\Entity\Sport;
use App\Entity\Trackdata;
use App\Entity\Training;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

#[Group('default')]
final class PowerCalculatorTest extends \PHPUnit\Framework\TestCase
{
    protected PowerCalculator $Calculator;

    protected Training $Activity;

    protected function setUp(): void
    {
        $this->Activity = new Training();
        $this->Activity->setSport(new Sport());

        $this->Calculator = new PowerCalculator();
    }

    /**
     * @param list<float>|null $distance
     * @param list<int|float>|null $elevation
     */
    protected function setDataToActivity(?array $distance = null, ?array $elevation = null): void
    {
        $this->Activity->getSport()
            ->setInternalSportId(InternalSport::Cycling->value);

        if ($elevation !== null) {
            $this->Activity->setRoute(new Route()->setElevationsCorrected($elevation));
        }

        if ($distance !== null) {
            $this->Activity->setTrackdata(new Trackdata()
                ->setDistance($distance)
                ->setTime(array_map(fn (float $v): float => 300.0 * $v, $distance)));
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
        $this->assertInstanceOf(Trackdata::class, $this->Activity->getTrackdata());
        $this->assertNull($this->Activity->getTrackdata()->getPower());
    }

    public function testActivityWithWrongSport(): void
    {
        $this->setDataToActivity([0.1, 0.2, 0.3, 0.4, 0.5], [100, 110, 120, 110, 100]);
        $this->Activity->getSport()
            ->setInternalSportId(InternalSport::Hiking->value);

        $this->Calculator->calculateFor($this->Activity);

        $this->assertNull($this->Activity->getPower());
        $this->assertNull($this->Activity->isPowerCalculated());
        $this->assertInstanceOf(Trackdata::class, $this->Activity->getTrackdata());
        $this->assertNull($this->Activity->getTrackdata()->getPower());
    }

    public function testThatPowerDataFromDeviceIsNotOverridden(): void
    {
        $this->setDataToActivity([0.1, 0.2, 0.3, 0.4, 0.5], [100, 110, 120, 110, 100]);
        $this->Activity->setPowerCalculated(false);
        $trackdata = $this->Activity->getTrackdata();
        $this->assertInstanceOf(Trackdata::class, $trackdata);
        $trackdata->setPower([42, 42, 42, 42, 42]);
        $this->Activity->setPower(314);

        $this->Calculator->calculateFor($this->Activity);

        $this->assertFalse($this->Activity->isPowerCalculated());
        $this->assertSame(314, $this->Activity->getPower());
        $this->assertEquals([42, 42, 42, 42, 42], $trackdata->getPower());
    }

    public function testSimpleExample(): void
    {
        $calculator = new PowerCalculator();

        $this->setDataToActivity([0.1, 0.2, 0.3, 0.4, 0.5], [100, 110, 120, 110, 100]);

        $calculator->calculateFor($this->Activity);

        $this->assertGreaterThan(0, $this->Activity->getPower());
        $this->assertTrue($this->Activity->isPowerCalculated());
        $power = $this->Activity->getTrackdata()?->getPower();
        $this->assertNotNull($power);
        $this->assertCount(5, $power);
    }

    /**
     * @param list<float> $distance
     * @param list<int|float> $elevation
     * @param list<int> $time
     * @param list<int> $expected
     */
    #[DataProvider('rides')]
    public function testPowerOfRide(array $distance, array $elevation, array $time, int $expectedAverage, array $expected): void
    {
        $this->setDataToActivity($distance, $elevation);
        $this->Activity->getTrackdata()?->setTime($time);

        $this->Calculator->calculateFor($this->Activity, 65.0, 10.0);

        $this->assertSame($expectedAverage, $this->Activity->getPower());
        $this->assertEquals($expected, $this->Activity->getTrackdata()?->getPower());
    }

    /**
     * @return iterable<string, array{list<float>, list<int|float>, list<int>, int, list<int>}>
     * @see http://www.gribble.org/cycling/power_v_speed.html
     */
    public static function rides(): iterable
    {
        yield 'flat, 32 km/h' => [[0.0892, 0.1784, 0.2676], [100, 100, 100], [10, 20, 30], 135, [135, 135, 135]];
        yield 'flat, 8 km/h' => [[0.0223, 0.0446, 0.0669], [100, 100, 100], [10, 20, 30], 8, [8, 8, 8]];
        yield '12 % uphill, 8 km/h' => [[0.0223, 0.0446, 0.0669], [100, 102.676, 105.352], [10, 20, 30], 205, [205, 205, 205]];
        yield 'hilly' => [[0.1, 0.2, 0.3, 0.4, 0.5, 0.6], [0, 1, 3, 8, 3, 3], [10, 20, 30, 40, 50, 60], 251, [256, 330, 551, 0, 183, 183]];
        yield 'break' => [[0.1, 0.2, 0.2, 0.3], [100, 100, 100, 100], [10, 20, 20, 30], 122, [183, 0, 183, 183]];
        yield 'single point' => [[0.1], [100], [10], 0, [0]];
    }

    public function testPowerIsRemovedIfItCannotBeCalculatedAnymore(): void
    {
        $this->Activity->setPowerCalculated(true);
        $this->Activity->setPower(200);

        $this->Calculator->calculateFor($this->Activity);

        $this->assertNull($this->Activity->getPower());
        $this->assertNull($this->Activity->isPowerCalculated());
    }

    public function testThatEnteredPowerIsNotOverridden(): void
    {
        $this->setDataToActivity([0.1, 0.2, 0.3], [100, 110, 120]);
        $this->Activity->setPower(200);

        $this->Calculator->calculateFor($this->Activity);

        $this->assertSame(200, $this->Activity->getPower());
        $this->assertNull($this->Activity->isPowerCalculated());
    }
}
