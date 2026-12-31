<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Component\Date\LocalTime;
use App\Entity\Account;
use App\Entity\Raceresult;
use App\Entity\Training;
use App\Repository\RaceresultRepository;
use App\Repository\TrainingRepository;
use App\Services\Recalculation\Task\VO2maxCorrectionFactorCalculation;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class RaceresultRepositoryTest extends AbstractRepositoryTestCase
{
    protected RaceresultRepository $RaceresultRepository;

    protected TrainingRepository $TrainingRepository;

    protected Account $Account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->RaceresultRepository = $this->getEntityManager()
            ->getRepository(Raceresult::class);
        $this->TrainingRepository = $this->getEntityManager()
            ->getRepository(Training::class);
        $this->Account = $this->getDefaultAccount();
    }

    public function testEmptyDatabase(): void
    {
        $this->assertNull($this->RaceresultRepository->findForAccount(1, 1));
        $this->assertEqualsWithDelta(1.0, $this->RaceresultRepository->getEffectiveVO2maxCorrectionFactor(
            $this->Account,
            $this->idOf($this->getDefaultAccountsRunningSport())
        ), PHP_FLOAT_EPSILON);
    }

    public function testFindPersonalBestDetailsForDistancesIsScopedToAccountAndSport(): void
    {
        $runningSport = $this->getDefaultAccountsRunningSport();

        $fastestRunningRace = $this->getActivityForDefaultAccount(null, 2300, 10.0, $runningSport);
        $this->insertRace('Fastest running race', $fastestRunningRace);
        $fastestRunningActivityId = $fastestRunningRace->getId();
        $this->assertNotNull($fastestRunningActivityId);

        $this->insertRace('Slower running race', $this->getActivityForDefaultAccount(null, 2500, 10.0, $runningSport));
        $fiveKilometerRace = $this->getActivityForDefaultAccount(null, 1100, 5.0, $runningSport);
        $this->insertRace('Running five kilometers', $fiveKilometerRace);
        $fiveKilometerActivityId = $fiveKilometerRace->getId();
        $this->assertNotNull($fiveKilometerActivityId);
        $this->insertRace('Cycling race', $this->getActivityForDefaultAccount(null, 1200, 10.0, $this->getDefaultAccountsCyclingSport()));

        $otherAccountActivity = new Training()
            ->setS(1000)
            ->setTime(time())
            ->setDistance(10.0)
            ->setSport($runningSport)
            ->setAccount($this->getEmptyAccount());
        $this->insertRace('Other account race', $otherAccountActivity);

        $personalBests = $this->RaceresultRepository->findPersonalBestDetailsForDistances(
            $this->Account,
            $this->idOf($runningSport),
            [10.0, 5.0, 21.1]
        );

        $this->assertSame([
            '5.00' => [
                'activity_id' => $fiveKilometerActivityId,
                'seconds' => 1100.0,
            ],
            '10.00' => [
                'activity_id' => $fastestRunningActivityId,
                'seconds' => 2300.0,
            ],
        ], $personalBests);
    }

    public function testStatisticsCanBeLimitedToPublicActivities(): void
    {
        $sport = $this->getDefaultAccountsRunningSport();
        $this->insertRace('Private race', $this->getActivityForDefaultAccount(1700000200, 1200, 5.0, $sport)->setPublic(false));
        $this->insertRace('Public race', $this->getActivityForDefaultAccount(1700000100, 1300, 5.0, $sport)->setPublic(true));

        $names = fn (bool $onlyPublic): array => array_column($this->RaceresultRepository->findForStatistics($this->Account, $this->idOf($sport), $onlyPublic), 'name');

        $this->assertSame(['Private race', 'Public race'], $names(false));
        $this->assertSame(['Public race'], $names(true));
    }

    public function testStatisticsOrderEqualDatesByDescendingActivityId(): void
    {
        $sport = $this->getDefaultAccountsRunningSport();
        $this->insertRace('First race', $this->getActivityForDefaultAccount(1700000200, 1200, 5.0, $sport));
        $this->insertRace('Second race', $this->getActivityForDefaultAccount(1700000200, 1300, 5.0, $sport));

        $this->assertSame(['Second race', 'First race'], array_column($this->RaceresultRepository->findForStatistics($this->Account, $this->idOf($sport)), 'name'));
    }

    public function testFindPersonalBestDetailsForCustomDistances(): void
    {
        $runningSport = $this->getDefaultAccountsRunningSport();
        $firstRace = $this->getActivityForDefaultAccount(null, 2064, 5.72, $runningSport);
        $this->insertRace('Custom 5.72 km race', $firstRace);
        $secondRace = $this->getActivityForDefaultAccount(null, 3196, 8.9, $runningSport);
        $this->insertRace('Custom 8.9 km race', $secondRace);

        $this->assertSame([
            '5.72' => [
                'activity_id' => $firstRace->getId(),
                'seconds' => 2064.0,
            ],
            '8.90' => [
                'activity_id' => $secondRace->getId(),
                'seconds' => 3196.0,
            ],
        ], $this->RaceresultRepository->findPersonalBestDetailsForDistances(
            $this->Account,
            $this->idOf($runningSport),
            [5.72, 8.9, 10.0]
        ));
    }

    public function testFindPersonalBestDetailsForDistancesPrefersFirstActivityIdForIdenticalTimes(): void
    {
        $sport = $this->getDefaultAccountsRunningSport();

        $first = $this->getActivityForDefaultAccount(1700000200, 180, 1.0, $sport);
        $this->insertRace('First recorded race', $first);
        $second = $this->getActivityForDefaultAccount(1700000100, 180, 1.0, $sport);
        $this->insertRace('Second recorded race', $second);

        $this->assertSame([
            '1.00' => [
                'activity_id' => $first->getId(),
                'seconds' => 180.0,
            ],
        ], $this->RaceresultRepository->findPersonalBestDetailsForDistances(
            $this->Account,
            $this->idOf($sport),
            [1.0]
        ));
    }

    public function testFindPersonalBestDetailsForDistancesReflectsNewFasterRace(): void
    {
        $sport = $this->getDefaultAccountsRunningSport();
        $this->assertSame([], $this->RaceresultRepository->findPersonalBestDetailsForDistances(
            $this->Account,
            $this->idOf($sport),
            [1.0]
        ));

        $first = $this->getActivityForDefaultAccount(1700000100, 200, 1.0, $sport);
        $this->insertRace('Initial best', $first);

        $this->assertSame([
            '1.00' => [
                'activity_id' => $first->getId(),
                'seconds' => 200.0,
            ],
        ], $this->RaceresultRepository->findPersonalBestDetailsForDistances(
            $this->Account,
            $this->idOf($sport),
            [1.0]
        ));

        $faster = $this->getActivityForDefaultAccount(1700000200, 180, 1.0, $sport);
        $this->insertRace('New best', $faster);

        $this->assertSame([
            '1.00' => [
                'activity_id' => $faster->getId(),
                'seconds' => 180.0,
            ],
        ], $this->RaceresultRepository->findPersonalBestDetailsForDistances(
            $this->Account,
            $this->idOf($sport),
            [1.0]
        ));
    }

    public function testFindPersonalBestDetailsForDistancesReturnsNoResultsForInvalidDistances(): void
    {
        $this->assertSame([], $this->RaceresultRepository->findPersonalBestDetailsForDistances($this->Account, 1, []));
        $this->assertSame([], $this->RaceresultRepository->findPersonalBestDetailsForDistances($this->Account, 1, ['invalid']));
    }

    public function testFindTrendResultsForDistanceFiltersAccountSportAndDistanceInChronologicalOrder(): void
    {
        $runningSport = $this->getDefaultAccountsRunningSport();
        $cyclingSport = $this->getDefaultAccountsCyclingSport();

        $laterActivity = $this->getActivityForDefaultAccount(1700000200, 2064, 5.72, $runningSport);
        $this->insertRace('Later race', $laterActivity);

        $earlierActivity = $this->getActivityForDefaultAccount(1700000100, 2100, 5.72, $runningSport);
        $this->insertRace('Earlier race', $earlierActivity);

        $this->insertRace('Different distance', $this->getActivityForDefaultAccount(1700000050, 1200, 5.0, $runningSport));
        $this->insertRace('Different sport', $this->getActivityForDefaultAccount(1700000050, 2000, 5.72, $cyclingSport));

        $otherAccountActivity = new Training()
            ->setS(1800)
            ->setTime(1700000000)
            ->setDistance(5.72)
            ->setSport($runningSport)
            ->setAccount($this->getEmptyAccount());
        $this->insertRace('Different account', $otherAccountActivity);

        $this->assertSame([
            [
                'time' => 1700000100,
                'id' => $earlierActivity->getId(),
                'official_time' => 2100.0,
            ],
            [
                'time' => 1700000200,
                'id' => $laterActivity->getId(),
                'official_time' => 2064.0,
            ],
        ], $this->RaceresultRepository->findTrendResultsForDistance(
            $this->Account,
            $this->idOf($runningSport),
            5.72
        ));
    }

    public function testFindTrendResultsForDistanceReturnsEmptyForNoMatchingRace(): void
    {
        $this->assertSame([], $this->RaceresultRepository->findTrendResultsForDistance(
            $this->Account,
            $this->idOf($this->getDefaultAccountsRunningSport()),
            5.72
        ));
    }

    public function testSingleRace(): void
    {
        $raceActivity = $this->getActivityForDefaultAccount(new DateTimeImmutable('2016-09-26 03:14:15')->getTimestamp(), 2400, 10.0);
        $this->insertRace('Awesome pirace', $raceActivity);
        $activityId = $this->idOf($raceActivity);
        $accountId = $this->idOf($this->Account);

        $this->assertNull($this->RaceresultRepository->findForAccount($activityId, $accountId + 1));
        $this->assertEquals(2400, $this->RaceresultRepository->findForAccount($activityId, $accountId)?->getOfficialTime());
        $this->assertEmpty($this->RaceresultRepository->findForSportAndYear($this->Account, $this->getDefaultAccountsRunningSport(), 2017));
        $this->assertEmpty($this->RaceresultRepository->findForSportAndYear($this->Account, $this->getDefaultAccountsCyclingSport(), 2016));
        $this->assertEmpty($this->RaceresultRepository->findForSportAndYear(new Account(1_700_000_000), $this->getDefaultAccountsRunningSport(), 2016));

        $races = $this->RaceresultRepository->findForSportAndYear($this->Account, $this->getDefaultAccountsRunningSport(), 2016);

        $this->assertCount(1, $races);
        $this->assertEquals(new DateTimeImmutable('2016-09-26 03:14:15')->getTimestamp(), $races[0]['time']);
        $this->assertEquals('10', $races[0][0]['officialDistance']);
        $this->assertEquals('Awesome pirace', $races[0][0]['name']);
        $this->assertFalse($this->getContainer()->get(\App\Services\Recalculation\RecalculationManager::class)->isTaskScheduled($this->Account, VO2maxCorrectionFactorCalculation::class));
    }

    public function testFindingVO2maxCorrectionFactorForSingleRace(): void
    {
        $activity = $this->getActivityForDefaultAccount(time(), 2400, 10.0);
        $activity->setPulseAvg(160)
            ->setUseVO2max(true);
        $this->insertRace('foobar', $activity);

        $expectedFactor = $activity->getVO2maxByTime() / $activity->getVO2max();

        $this->assertEqualsWithDelta($expectedFactor, $this->RaceresultRepository->getEffectiveVO2maxCorrectionFactor(
            $this->Account,
            $this->idOf($this->getDefaultAccountsRunningSport())
        ), 0.01);
        $this->assertTrue($this->getContainer()->get(\App\Services\Recalculation\RecalculationManager::class)->isTaskScheduled($this->Account, VO2maxCorrectionFactorCalculation::class));
    }

    public function testFindingVO2maxCorrectionFactorForMultipleRaces(): void
    {
        $activity = $this->getActivityForDefaultAccount(time(), 2400, 10.0);
        $activity->setPulseAvg(160)
            ->setUseVO2max(true);
        $this->insertRace('foobar', $activity);

        $activity = $this->getActivityForDefaultAccount(time(), 2100, 10.0);
        $activity->setPulseAvg(140)
            ->setUseVO2max(true);
        $this->insertRace('foobar', $activity);

        $activity = $this->getActivityForDefaultAccount(time(), 1200, 5.0);
        $activity->setPulseAvg(180)
            ->setUseVO2max(true);
        $this->insertRace('foobar', $activity);

        $expectedFactor = $activity->getVO2maxByTime() / $activity->getVO2max();

        $activity = $this->getActivityForDefaultAccount(time(), 2400, 5.0);
        $activity->setPulseAvg(100)
            ->setUseVO2max(true);
        $this->insertRace('foobar', $activity);

        $this->assertEqualsWithDelta($expectedFactor, $this->RaceresultRepository->getEffectiveVO2maxCorrectionFactor(
            $this->Account,
            $this->idOf($this->getDefaultAccountsRunningSport())
        ), 0.01);
    }

    public function testCorrectionFactorUsesTheBestRatioAmongTheThreeHighestTimeBasedValues(): void
    {
        foreach ([[50.0, 60.0], [40.0, 58.0], [50.0, 55.0], [20.0, 50.0]] as $index => [$heartRate, $time]) {
            $activity = $this->getActivityForDefaultAccount(1700000000 + $index * 86400, 2400, 10.0);
            $this->insertRace('Correction factor race', $activity);
            $activity->setVO2max($heartRate)->setVO2maxByTime($time)->setUseVO2max(true);
        }

        $this->getEntityManager()->flush();

        $this->assertEqualsWithDelta(1.45, $this->RaceresultRepository->getEffectiveVO2maxCorrectionFactor(
            $this->Account,
            $this->idOf($this->getDefaultAccountsRunningSport())
        ), 0.0001);
    }

    public function testCorrectionFactorIgnoresUnusableRacesAndOtherSportsAndAccounts(): void
    {
        $runningSport = $this->getDefaultAccountsRunningSport();
        $cyclingSport = $this->getDefaultAccountsCyclingSport();

        foreach ([
            [$runningSport, 50.0, 55.0, true],
            [$runningSport, 0.0, 90.0, true],
            [$runningSport, 30.0, 90.0, false],
            [$cyclingSport, 30.0, 90.0, true],
        ] as $index => [$sport, $heartRate, $time, $useVo2max]) {
            $activity = $this->getActivityForDefaultAccount(1700000000 + $index * 86400, 2400, 10.0, $sport);
            $this->insertRace('Correction factor filter', $activity);
            $activity->setVO2max($heartRate)->setVO2maxByTime($time)->setUseVO2max($useVo2max);
        }

        $otherActivity = $this->getActivityForDefaultAccount(null, 2400, 10.0, $runningSport)
            ->setAccount($this->getEmptyAccount());
        $otherRace = $this->insertRace('Other account race', $otherActivity);
        $otherActivity->setVO2max(30.0)->setVO2maxByTime(90.0)->setUseVO2max(true);
        $this->getEntityManager()->flush();

        $this->assertEqualsWithDelta(1.1, $this->RaceresultRepository->getEffectiveVO2maxCorrectionFactor(
            $this->Account,
            $this->idOf($runningSport)
        ), 0.0001);

        $otherRace->setAccount($this->Account);
        $this->getEntityManager()->flush();

        $this->assertEqualsWithDelta(1.1, $this->RaceresultRepository->getEffectiveVO2maxCorrectionFactor(
            $this->Account,
            $this->idOf($runningSport)
        ), 0.0001);
    }

    protected function insertRace(string $name, Training $activity): Raceresult
    {
        $this->TrainingRepository->save($activity);

        $race = new Raceresult();
        $race->fillFromActivity($activity);
        $race->setName($name);

        $this->RaceresultRepository->save($race);

        return $race;
    }

    #[DataProvider('serverTimezones')]
    public function testRacesOfAYearStartAndEndAtLocalMidnightInAnyServerTimezone(string $serverTimezone): void
    {
        foreach (['2015-12-31 23:59:59', '2016-01-01 00:00:00', '2016-12-31 23:59:59', '2017-01-01 00:00:00'] as $localTime) {
            $this->insertRace($localTime, $this->getActivityForDefaultAccount(LocalTime::fromString($localTime)->getTimestamp(), 2400, 10.0));
        }

        $originalTimezone = date_default_timezone_get();
        date_default_timezone_set($serverTimezone);

        try {
            $races = $this->RaceresultRepository->findForSportAndYear($this->Account, $this->getDefaultAccountsRunningSport(), 2016);
        } finally {
            date_default_timezone_set($originalTimezone);
        }

        $names = array_column(array_column($races, 0), 'name');
        sort($names);

        $this->assertSame(['2016-01-01 00:00:00', '2016-12-31 23:59:59'], $names);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function serverTimezones(): iterable
    {
        yield 'Berlin' => ['Europe/Berlin'];
        yield 'New York' => ['America/New_York'];
    }
}
