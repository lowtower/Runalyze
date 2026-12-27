<?php

declare(strict_types=1);

namespace App\Tests\Bridge\Activity\Calculation;

use App\Bridge\Activity\Calculation\NightDetector;
use App\Component\Account\TimezoneIds;
use App\Component\Date\LocalTime;
use App\Entity\Account;
use App\Entity\Route;
use App\Entity\Training;
use League\Geotools\Coordinate\Coordinate;
use League\Geotools\Geohash\Geohash;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

#[Group('default')]
final class NightDetectorTest extends \PHPUnit\Framework\TestCase
{
    protected NightDetector $Detector;

    protected Training $Activity;

    protected function setUp(): void
    {
        $this->Activity = new Training()
            ->setAccount(new Account(1_700_000_000)->setTimezone(TimezoneIds::idOf('Europe/Berlin')))
            ->setRoute(new Route());

        $this->Detector = new NightDetector();
    }

    public function testEmptyActivity(): void
    {
        $this->assertNull($this->Detector->isActivityAtNight($this->Activity));
    }

    public function testGeohashesWithoutAStartpointLeaveNightUnknown(): void
    {
        $route = new Route();
        $route->setGeohashes([]);
        $this->Activity->setRoute($route);

        foreach ([null, ''] as $startpoint) {
            $route->setStartpoint($startpoint);
            $this->assertNull($this->Detector->isActivityAtNight($this->Activity));
        }
    }

    public function testActivityWithoutRoute(): void
    {
        $this->Activity->setRoute();

        $this->assertNull($this->Detector->isActivityAtNight($this->Activity));
    }

    public function testSomeValuesFromCentralEurope(): void
    {
        $this->checkData([
            ['2016-01-13 08:00:00', [49.44, 7.45], true], // Kaiserslautern, de
            ['2016-01-13 17:00:00', [49.44, 7.45], true],
            ['2016-01-21 17:00:00', [49.44, 7.45], false],
            ['2016-02-03 08:00:00', [49.44, 7.45], false],
            ['2016-03-26 07:00:00', [49.44, 7.45], false],
            ['2016-03-26 19:00:00', [49.44, 7.45], true],
            ['2016-03-27 07:00:00', [49.44, 7.45], true], // summertime
            ['2016-03-27 19:00:00', [49.44, 7.45], false],
            ['2016-10-29 08:00:00', [49.44, 7.45], true],
            ['2016-10-29 18:00:00', [49.44, 7.45], false],
            ['2016-10-30 08:00:00', [49.44, 7.45], false], // wintertime
            ['2016-10-30 18:00:00', [49.44, 7.45], true],
        ]);
    }

    /**
     * @param list<array{string, array{float, float}, bool}> $testData [['time string', [lat, lng], true|false], ...]
     */
    protected function checkData(array $testData): void
    {
        $route = new Route()->setGeohashes([]);
        $this->Activity->setRoute($route);

        foreach ($testData as $data) {
            /** @var Geohash $geohashObj */
            $geohashObj = new Geohash()->encode(new Coordinate($data[1]));
            $this->Activity->setTime(LocalTime::fromString($data[0])->getTimestamp());
            $route->setStartpoint($geohashObj->getGeohash());

            $this->assertEquals(
                $data[2],
                $this->Detector->isActivityAtNight($this->Activity),
                'Tried to test ' . $data[0] . ' at ' . implode('/', $data[1])
            );
        }
    }

    public function testThatDurationIsRespected(): void
    {
        $detector = new NightDetector();

        /** @var Geohash $geohashObj */
        $geohashObj = new Geohash()->encode(new Coordinate([49.44, 7.45]));
        $this->Activity->setRoute(new Route()->setGeohashes([])->setStartpoint($geohashObj->getGeohash()));
        $this->Activity->setTime(LocalTime::fromString('2016-01-13 08:00:00')->getTimestamp());

        $this->assertTrue($detector->isActivityAtNight($this->Activity));

        $this->Activity->setS(3600);

        $this->assertFalse($detector->isActivityAtNight($this->Activity));
    }

    /**
     * @param array{float, float} $coordinate
     */
    #[DataProvider('activitiesAwayFromHome')]
    public function testStoredOffsetIsUsedInsteadOfTheTimezoneOfTheAccount(array $coordinate, int $offsetInHours, string $localTime, bool $expected): void
    {
        /** @var Geohash $geohash */
        $geohash = new Geohash()->encode(new Coordinate($coordinate));
        $this->Activity->setRoute(new Route()->setGeohashes([])->setStartpoint($geohash->getGeohash()))
            ->setTimezoneOffset(60 * $offsetInHours)
            ->setTime(LocalTime::fromString('2026-06-15 ' . $localTime)->getTimestamp());

        $this->assertSame($expected, $this->Detector->isActivityAtNight($this->Activity));
    }

    /**
     * @return iterable<string, array{array{float, float}, int, string, bool}>
     */
    public static function activitiesAwayFromHome(): iterable
    {
        yield 'New York, morning' => [[40.71, -74.0], -4, '08:00', false];
        yield 'New York, late evening' => [[40.71, -74.0], -4, '23:00', true];
        yield 'Los Angeles, early morning' => [[34.05, -118.24], -7, '05:00', true];
        yield 'Los Angeles, afternoon' => [[34.05, -118.24], -7, '17:00', false];
        yield 'Honolulu, noon' => [[21.3, -157.86], -10, '12:00', false];
        yield 'Auckland, morning' => [[-36.85, 174.76], 12, '09:00', false];
        yield 'Auckland, evening' => [[-36.85, 174.76], 12, '19:00', true];
        yield 'Kiritimati, noon' => [[1.87, -157.4], 14, '12:00', false];
        yield 'Kiritimati, late evening' => [[1.87, -157.4], 14, '22:00', true];
        yield 'Tromso, polar day' => [[69.65, 18.96], 2, '23:30', false];
    }
}
