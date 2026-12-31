<?php

declare(strict_types=1);

namespace App\Tests\Entity\Adapter;

use App\Bridge\Activity\Calculation\HeartRateEnergyModel;
use App\Component\Account\Gender;
use App\Component\Activity\StrokeType;
use App\Component\Activity\Value\EnergySource;
use App\Component\Date\LocalTime;
use App\Component\Sport\InternalSport;
use App\Entity\Adapter\ActivityAdapter;
use App\Entity\Route;
use App\Entity\Sport;
use App\Entity\Swimdata;
use App\Entity\Trackdata;
use App\Entity\Training;
use App\Services\Import\TimezoneLookup;
use PHPUnit\Framework\Attributes\DataProvider;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class ActivityAdapterTest extends \PHPUnit\Framework\TestCase
{
    protected Training $Activity;

    protected ActivityAdapter $Adapter;

    protected function setUp(): void
    {
        $this->Activity = new Training();
        $this->Adapter = new ActivityAdapter($this->Activity);
    }

    public function testEmptyActivity(): void
    {
        $this->assertFalse($this->Adapter->isRunning());
        $this->assertFalse($this->Adapter->isCycling());
        $this->assertFalse($this->Adapter->isSwimming());
        $this->assertFalse($this->Adapter->isRelevantForCurrentEffectiveVO2maxShape(1, new LocalTime(1_700_000_000)));
        $this->assertFalse($this->Adapter->isRelevantForCurrentMarathonShape(1, new LocalTime(1_700_000_000)));
    }

    public function testCalculationsForEmptyActivity(): void
    {
        $this->Adapter->calculatePower();
        $this->Adapter->calculateClimbScore();
        $this->Adapter->calculateValuesForSwimming();
        $this->Adapter->calculateIfActivityWasAtNight();
        $this->Adapter->calculateTrimp(Gender::None, 200, 60);

        $this->assertNull($this->Activity->getPower());
        $this->assertNull($this->Activity->isPowerCalculated());
        $this->assertNull($this->Activity->getClimbScore());
        $this->assertNull($this->Activity->getPercentageFlat());
        $this->assertNull($this->Activity->getSwolf());
        $this->assertNull($this->Activity->getTotalStrokes());
        $this->assertNull($this->Activity->isNight());
        $this->assertSame(0, $this->Activity->getTrimp());
    }

    public function testAgeOfActivity(): void
    {
        $now = LocalTime::fromString('2026-03-31 12:00');
        $this->Activity->setTime(LocalTime::fromString('2026-03-29 12:00')->getTimestamp());

        $this->assertFalse($this->Adapter->isNotOlderThanXDays(1, $now));
        $this->assertTrue($this->Adapter->isNotOlderThanXDays(2, $now));
    }

    public function testAgeOfActivityForNow(): void
    {
        $now = LocalTime::fromString('2026-03-31 12:00');
        $this->Activity->setTime($now->getTimestamp());

        $this->assertTrue($this->Adapter->isNotOlderThanXDays(0, $now));
    }

    public function testCalculationOfSwimmingValues(): void
    {
        $this->Activity->setS(323);

        $this->Activity->setSwimdata(new Swimdata()
            ->setStroke([32, 27, 28, 25])
            ->setStroketype([StrokeType::Freestyle->value, StrokeType::Freestyle->value, StrokeType::Freestyle->value, StrokeType::Freestyle->value]));

        $this->Adapter->calculateValuesForSwimming();

        $this->assertSame(112, $this->Activity->getTotalStrokes());
        $this->assertSame(109, $this->Activity->getSwolf());
    }

    public function testCalculationOfSwimmingValuesIgnoresBreaksForSwolf(): void
    {
        $this->Activity->setS(323);

        $this->Activity->setSwimdata(new Swimdata()
            ->setStroke([32, 0, 27, 28, 25])
            ->setStroketype([StrokeType::Freestyle->value, StrokeType::Break->value, StrokeType::Freestyle->value, StrokeType::Freestyle->value, StrokeType::Freestyle->value]));

        $this->Adapter->calculateValuesForSwimming();

        $this->assertSame(112, $this->Activity->getTotalStrokes());
        $this->assertSame(109, $this->Activity->getSwolf());
    }

    public function testSwolfIsNullIfOnlyBreakLapsExist(): void
    {
        $this->Activity->setS(300);

        $this->Activity->setSwimdata(new Swimdata()
            ->setStroke([0, 0, 0])
            ->setStroketype([StrokeType::Break->value, StrokeType::Break->value, StrokeType::Break->value]));

        $this->Adapter->calculateSwolf();

        $this->assertNull($this->Activity->getSwolf());
    }

    public function testCalculationOfSwolfReturnsNullForEmptyTrackdataTime(): void
    {
        $this->Activity->setTrackdata(new Trackdata()
            ->setTime([]));

        $this->Activity->setSwimdata(new Swimdata()
            ->setStroke([32, 27]));

        $this->Adapter->calculateValuesForSwimming();

        $this->assertSame(59, $this->Activity->getTotalStrokes());
        $this->assertNull($this->Activity->getSwolf());
    }

    public function testCalculationOfEnergyConsumption(): void
    {
        $this->Activity->setSport(new Sport()
            ->setKcal(720));
        $this->Activity->setS(1800);

        $this->Adapter->calculateEnergyConsumptionIfEmpty();

        $this->assertSame(360, $this->Activity->getKcal());
        $this->assertSame(EnergySource::Estimated, $this->Activity->getKcalSource());

        $this->Activity->setKcal(371);
        $this->Activity->setKcalSource(EnergySource::Device);

        $this->Adapter->calculateEnergyConsumptionIfEmpty();

        $this->assertSame(371, $this->Activity->getKcal());
        $this->assertSame(EnergySource::Device, $this->Activity->getKcalSource());
    }

    public function testHeartRateIsPreferredForCalculationOfEnergyConsumption(): void
    {
        $model = HeartRateEnergyModel::forAthlete(Gender::Male, 75.0, 35);
        $this->Activity->setSport(new Sport()->setKcal(720));
        $this->Activity->setS(3600);

        $this->Adapter->calculateEnergyConsumptionIfEmpty($model);

        $this->assertSame(720, $this->Activity->getKcal());

        $this->Activity->setKcal(null);
        $this->Activity->setPulseAvg(150);

        $this->Adapter->calculateEnergyConsumptionIfEmpty($model);

        $this->assertSame(882, $this->Activity->getKcal());
    }

    public function testCalculationOfEnergyConsumptionWithoutSportDoesNotCrash(): void
    {
        $this->Activity->setS(1800);

        $this->Adapter->calculateEnergyConsumptionIfEmpty();

        $this->assertNull(
            $this->Activity->getKcal(),
            'Without a sport, energy consumption cannot be calculated - '
            . 'getKcal() should remain null (its default), not crash.'
        );
        $this->assertNull($this->Activity->getKcalSource());
    }

    public function testCalculationOfClimbScore(): void
    {
        $this->Activity->setTrackdata(new Trackdata()
            ->setDistance([0.0, 1.0, 2.0, 3.0, 4.0, 5.0]));

        $this->Activity->setRoute(new Route()
            ->setElevationsCorrected([0, 0, 100, 250, 250, 250]));

        $this->Adapter->calculateClimbScore();

        $this->assertEqualsWithDelta(0.4, $this->Activity->getPercentageHilly(), PHP_FLOAT_EPSILON);
        $this->assertGreaterThan(0.0, $this->Activity->getClimbScore());
        $this->assertLessThan(10.0, $this->Activity->getClimbScore());

        $this->assertEquals([0, 0, 100, 250, 250, 250], $this->Activity->getRoute()?->getElevationsCorrected());
    }

    public function testCalculationOfClimbScoreForStepwiseElevationProfile(): void
    {
        $this->Activity->setTrackdata(new Trackdata()
            ->setDistance(range(0.0, 29.0, 1.0)));

        $elevations = array_fill(0, 10, 0) + array_fill(10, 10, 500) + array_fill(20, 10, 0);
        $this->Activity->setRoute(new Route()->setElevationsCorrected($elevations));

        $this->Adapter->calculateClimbScore();

        $this->assertGreaterThan(0.62, $this->Activity->getPercentageHilly());
        $this->assertLessThan(0.72, $this->Activity->getPercentageHilly());
        $this->assertGreaterThan(0.0, $this->Activity->getClimbScore());
        $this->assertLessThan(10.0, $this->Activity->getClimbScore());

        $this->assertEquals($elevations, $this->Activity->getRoute()?->getElevationsCorrected());
    }

    public function testSimpleCalculatedValuesForRunning(): void
    {
        $sport = new Sport();
        $sport->setInternalSportId(InternalSport::Running->value);

        $this->Activity->setSport($sport);
        $this->Activity->setDistance(3.6);
        $this->Activity->setS(1800);
        $this->Activity->setCadence(60);
        $this->Activity->setVerticalOscillation(8);

        $this->Adapter->updateSimpleCalculatedValues();

        $this->assertSame(100, $this->Activity->getStrideLength());
        $this->assertSame(8, $this->Activity->getVerticalRatio());

        $this->Activity->setCadence(0);
        $this->Adapter->updateSimpleCalculatedValues();

        $this->assertNull($this->Activity->getStrideLength());
        $this->assertNull($this->Activity->getVerticalRatio());
    }

    #[DataProvider('localTimesCloseToAClockChange')]
    public function testTimezoneOffsetFromCoordinatesIsTheOffsetAtTheLocalTime(string $localTime, string $timezone, int $offset): void
    {
        $this->guessTimezone($localTime, [$timezone]);

        $this->assertSame($offset, $this->Activity->getTimezoneOffset());
        $this->assertSame($localTime, gmdate('Y-m-d H:i:s', $this->Activity->getTime()));
    }

    /**
     * @param list<string> $timezones
     */
    #[DataProvider('overlappingTimezones')]
    public function testOverlappingTimezonesNeedTheSameOffset(string $localTime, array $timezones, ?int $offset): void
    {
        $this->guessTimezone($localTime, $timezones);

        $this->assertSame($offset, $this->Activity->getTimezoneOffset());
    }

    /**
     * @return iterable<string, array{string, list<string>, int|null}>
     */
    public static function overlappingTimezones(): iterable
    {
        yield 'no timezone' => ['2026-07-01 12:00:00', [], null];
        yield 'same offset' => ['2026-07-01 12:00:00', ['Africa/Juba', 'Africa/Khartoum'], 120];
        yield 'different offsets' => ['2026-07-01 12:00:00', ['Asia/Tbilisi', 'Europe/Moscow'], null];
        yield 'same summer time' => ['2026-07-01 12:00:00', ['Asia/Hebron', 'Asia/Jerusalem'], 180];
        yield 'only one of them in summer time' => ['2026-03-27 12:00:00', ['Asia/Hebron', 'Asia/Jerusalem'], null];
    }

    /**
     * @param list<string> $timezones
     */
    private function guessTimezone(string $localTime, array $timezones): void
    {
        $route = new Route();
        $route->setGeohashes(['u0v90mey4wr9', 'u0v90rp9092c']);

        $this->Activity->setTime(LocalTime::fromString($localTime)->getTimestamp());
        $this->Activity->setRoute($route);

        $timezoneLookup = $this->createStub(TimezoneLookup::class);
        $timezoneLookup->method('isPossible')->willReturn(true);
        $timezoneLookup->method('getTimezonesForCoordinate')->willReturn($timezones);

        $this->Adapter->guessTimezoneBasedOnCoordinates($timezoneLookup);
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function localTimesCloseToAClockChange(): iterable
    {
        yield 'Berlin before summer time' => ['2026-03-29 01:30:00', 'Europe/Berlin', 60];
        yield 'Berlin after summer time started' => ['2026-03-29 03:30:00', 'Europe/Berlin', 120];
        yield 'New York after summer time started' => ['2026-03-08 04:00:00', 'America/New_York', -240];
    }
}
