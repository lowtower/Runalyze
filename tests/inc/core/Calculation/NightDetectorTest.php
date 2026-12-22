<?php

declare(strict_types=1);

namespace Runalyze\Calculation;

use DateTimeImmutable;
use League\Geotools\Coordinate\Coordinate;
use League\Geotools\Geohash\Geohash;
use Runalyze\Model\Activity;
use Runalyze\Model\Route;
use Runalyze\Model\Trackdata;
use Runalyze\Tests\Fake\FakeContext;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Util\LocalTime;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class NightDetectorTest extends \PHPUnit\Framework\TestCase
{
    public function testEmptyDetector(): void
    {
        $Detector = new NightDetector();

        $this->assertFalse($Detector->isKnown());
        $this->assertFalse($Detector->isNight());
        $this->assertNull($Detector->value());
    }

    public function testInvalidTimestamp(): void
    {
        $this->expectException(\TypeError::class);
        $Detector = new NightDetector();
        // @phpstan-ignore argument.type (Intentionally invalid timestamp to verify type enforcement.)
        $Detector->setFrom('invalid', new Coordinate([0.0, 0.0]));
    }

    public function testSetFromThrowsInvalidArgumentExceptionForNullTimestamp(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $Detector = new NightDetector();
        $Detector->setFrom(null, new Coordinate([0.0, 0.0]));
    }

    public function testConstructorTreatsTimestampZeroAsValidUnlikeDefaultFalse(): void
    {
        $Detector = new NightDetector(0, new Coordinate([49.44, 7.45]));

        $this->assertTrue($Detector->isKnown());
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
            ['2016-10-29 08:00:00 Europe/Berlin', [49.44, 7.45], true], // with explicit central europe time zone
            ['2016-10-29 18:00:00 Europe/Berlin', [49.44, 7.45], false],
            ['2016-10-30 08:00:00 Europe/Berlin', [49.44, 7.45], false], // wintertime
            ['2016-10-30 18:00:00 Europe/Berlin', [49.44, 7.45], true],
        ]);
    }

    /**
     * @param list<array{string, array{float, float}, bool}> $testData [['time string', [lat, lng], true|false], ...]
     */
    protected function checkData(array $testData): void
    {
        foreach ($testData as $data) {
            $this->assertEquals(
                $data[2],
                new NightDetector(new DateTimeImmutable($data[0])->getTimestamp(), new Coordinate($data[1]))->isNight(),
                'Tried to test ' . $data[0] . ' at ' . implode('/', $data[1])
            );
        }
    }

    public function testThatDurationIsRespected(): void
    {
        /** @var Geohash $geohashObj */
        $geohashObj = new Geohash()->encode(new Coordinate([49.44, 7.45]));
        $Detector = new NightDetector();
        $Context = FakeContext::withDefaultSport(
            new Activity\Entity([
                Activity\Entity::TIMESTAMP => LocalTime::fromString('2016-01-13 08:00:00')->getTimestamp(),
                Activity\Entity::TIME_IN_SECONDS => 0,
            ], new FakeTranslator()),
            new Trackdata\Entity([]),
            new Route\Entity([
                Route\Entity::GEOHASHES => [
                    $geohashObj->getGeohash(),
                ],
            ])
        );
        $Context->route()
            ->synchronize();

        $this->assertTrue($Detector->setFromEntities($Context->activity(), $Context->route())->isNight());

        $Context->activity()
            ->set(Activity\Entity::TIME_IN_SECONDS, 3600);
        $this->assertFalse($Detector->setFromEntities($Context->activity(), $Context->route())->isNight());
    }

    public function testContextWithoutRoute(): void
    {
        $Context = FakeContext::onlyWithActivity(
            new Activity\Entity([
                Activity\Entity::TIMESTAMP => time(),
                Activity\Entity::TIME_IN_SECONDS => 600,
            ], new FakeTranslator())
        );
        $Detector = new NightDetector();
        $Detector->setFromEntities($Context->activity(), $Context->route());

        $this->assertFalse($Detector->isKnown());
    }

    public function testRouteWithoutCoordinates(): void
    {
        $Detector = new NightDetector();
        $Detector->setFromEntities(
            new Activity\Entity([
                Activity\Entity::TIMESTAMP => time(),
                Activity\Entity::TIME_IN_SECONDS => 600,
            ], new FakeTranslator()),
            new Route\Entity([
                Route\Entity::DISTANCE => 10,
            ])
        );

        $this->assertFalse($Detector->isKnown());
    }
}
