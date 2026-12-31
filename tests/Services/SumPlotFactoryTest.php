<?php

declare(strict_types=1);

namespace App\Tests\Services;

use App\Component\Chart\Sum\SumChartRange;
use App\Component\Configuration\Parameter\DistanceUnitSystem;
use App\Component\Configuration\Parameter\WeekStart;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Running\MarathonShape;
use App\Component\Sport\InternalSport;
use App\Entity\Account;
use App\Repository\TrainingRepository;
use App\Services\Configuration\ConfigurationManager;
use App\Services\SumPlotFactory;
use App\Tests\Fake\FakeTranslator;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\InputBag;

#[Group('requiresSqlite')]
final class SumPlotFactoryTest extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        $this->connection->executeStatement('CREATE TABLE custom_sport (id INTEGER PRIMARY KEY, accountid INTEGER, name TEXT, distances INTEGER, is_main INTEGER DEFAULT 0, internal_sport_id INTEGER DEFAULT 0)');
        $this->connection->executeStatement('CREATE TABLE custom_type (id INTEGER PRIMARY KEY, accountid INTEGER, sportid INTEGER, name TEXT, abbr TEXT)');
        $this->connection->executeStatement('CREATE TABLE custom_training (id INTEGER PRIMARY KEY, accountid INTEGER, sportid INTEGER, typeid INTEGER, time INTEGER, s REAL, distance REAL, trimp INTEGER, is_public INTEGER DEFAULT 1)');
        $this->connection->executeStatement('CREATE TABLE custom_raceresult (accountid INTEGER, activity_id INTEGER, official_time REAL)');
    }

    protected function tearDown(): void
    {
        $this->connection->close();
    }

    /**
     * @param array<string, mixed> $variables
     */
    private function factory(TrainingRepository $repository, array $variables = [], ?ClockInterface $clock = null): SumPlotFactory
    {
        $translator = new FakeTranslator();
        $manager = $this->createStub(ConfigurationManager::class);
        $manager->method('getList')->willReturn(new RunalyzeConfigurationList($translator, $variables));

        return new SumPlotFactory($translator, $repository, $this->connection, $manager, 'custom_', $clock ?? new MockClock('2026-07-15 12:00:00 UTC'));
    }

    public function testThePlotUsesTheSameExplicitAccountForTotalsAndDistanceMode(): void
    {
        $accountId = 1;
        $sportId = 765432;
        $year = 2026;
        $time = new DateTimeImmutable($year . '-06-15 12:00 UTC')->getTimestamp();
        $this->connection->executeStatement('INSERT INTO `custom_sport` (`id`, `accountid`, `name`, `distances`) VALUES (?, ?, ?, 1)', [$sportId, $accountId, 'Test sport']);
        $this->connection->executeStatement('INSERT INTO custom_training (accountid, sportid, time, s, distance) VALUES (?, ?, ?, ?, ?)', [$accountId, $sportId, $time, 3600, 17.5]);
        $this->connection->executeStatement('INSERT INTO custom_training (accountid, sportid, time, s, distance) VALUES (?, ?, ?, ?, ?)', [0, $sportId, $time, 7200, 0]);

        $account = $this->createStub(Account::class);
        $account->method('getId')->willReturn($accountId);
        $repository = $this->createStub(TrainingRepository::class);
        $repository->method('getStartTime')->willReturn($time);

        $query = new InputBag([
            'y' => (string) $year,
            'sportid' => (string) $sportId,
        ]);

        $factory = $this->factory($repository);
        $data = $factory->create($account, $query, '/plot');
        $spec = json_decode($data['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('monthKM' . $year . '_' . $sportId, $data['chart']['id']);
        $this->assertSame(800, $data['chart']['width']);
        $this->assertSame(500, $data['chart']['height']);
        $this->assertArrayNotHasKey('plot_js', $data);
        $this->assertArrayNotHasKey('plot_div', $data);
        $this->assertSame('category', $spec['xAxis']['type']);
        $this->assertCount(12, $spec['xAxis']['categories']);
        $this->assertSame('km', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertSame('bar', $spec['series'][0]['type']);
        $this->assertSame('activity-totals', $spec['series'][0]['stack']);
        $this->assertSame([5, 17.5], $spec['series'][0]['data'][5]);
        $this->assertEqualsWithDelta(20.0, $spec['yAxes'][0]['max'], PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(1.0, $spec['series'][0]['markings'][0]['from'], PHP_FLOAT_EPSILON);

        $query->set('type', 'week');
        $weekly = $factory->create($account, $query, '/plot');
        $weeklySpec = json_decode($weekly['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('weekKM' . $year . '_' . $sportId, $weekly['chart']['id']);
        $this->assertCount((int) gmdate('W', new DateTimeImmutable($year . '-12-28 00:00 UTC')->getTimestamp()), $weeklySpec['xAxis']['categories']);
        $this->assertSame('km', $weeklySpec['yAxes'][0]['formatter']['unit']);
        $this->assertEqualsWithDelta(17.5, array_sum(array_column($weeklySpec['series'][0]['data'], 1)), PHP_FLOAT_EPSILON);
        $query->remove('type');

        $imperial = $this->factory($repository, [
            'general.DISTANCE_UNIT_SYSTEM' => DistanceUnitSystem::IMPERIAL,
        ])->create($account, $query, '/plot');
        $spec = json_decode($imperial['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('mi', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertEqualsWithDelta(17.5 * DistanceUnitSystem::MILE_MULTIPLIER, $spec['series'][0]['data'][5][1], 0.000001);
        $this->assertEqualsWithDelta(DistanceUnitSystem::MILE_MULTIPLIER, $spec['series'][0]['markings'][0]['from'], 0.000001);

        $this->connection->executeStatement('INSERT INTO custom_training (accountid, sportid, time, s, distance) VALUES (?, ?, ?, ?, ?)', [$accountId, $sportId, $time, 3600, 0]);

        $data = $factory->create($account, $query, '/plot');
        $spec = json_decode($data['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('h', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertSame(1, $spec['yAxes'][0]['minInterval']);
        $this->assertSame([5, 2.0], $spec['series'][0]['data'][5]);

        $this->assertStringContainsString('y=' . $year . '&', $this->navigationUrls($data));
        $this->assertStringNotContainsString('y=' . ($year - 1) . '&', $this->navigationUrls($data));

        $query->set('y', (string) ($year - 1));
        $invalid = $factory->create($account, $query, '/plot');
        $this->assertNull($invalid['chart']);
        $this->assertSame('There are no data for this timerange.', $invalid['error']);

        $query->set('y', (string) ($year + 1));
        $this->assertNull($factory->create($account, $query, '/plot')['chart']);
    }

    public function testMissingStartTimeDisablesChartsForEveryRequestedRange(): void
    {
        $account = $this->createStub(Account::class);
        $account->method('getId')->willReturn(1);
        $repository = $this->createStub(TrainingRepository::class);
        $repository->method('getStartTime')->willReturn(null);
        $factory = $this->factory($repository);
        $year = 2026;

        foreach ([
            'week',
            'month',
        ] as $type) {
            foreach ([
                (string) $year,
                'last6months',
                'last12months',
            ] as $range) {
                $data = $factory->create($account, new InputBag([
                    'type' => $type,
                    'y' => $range,
                ]), '/plot');

                $this->assertNull($data['chart']);
                $this->assertSame('There are no data for this timerange.', $data['error']);
                $this->assertStringContainsString('y=' . $year . '&', $this->navigationUrls($data));
                $this->assertStringNotContainsString('y=' . ($year - 1) . '&', $this->navigationUrls($data));
            }
        }
    }

    public function testAccountWithoutIdIsRejected(): void
    {
        $repository = $this->createMock(TrainingRepository::class);
        $repository->expects($this->never())->method('getStartTime');
        $factory = $this->factory($repository);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Cannot create a sum chart for an account without an ID.');
        $factory->create(new Account(1_700_000_000), new InputBag(), '/plot');
    }

    public function testGroupedTrimpKeepsDuplicateTypeLabelsAndStackedTotals(): void
    {
        $accountId = 1;
        $sportId = 765433;
        $firstTypeId = 765434;
        $secondTypeId = 765435;
        $year = 2026;
        $time = new DateTimeImmutable($year . '-06-15 12:00 UTC')->getTimestamp();
        $this->connection->executeStatement('INSERT INTO `custom_sport` (`id`, `accountid`, `name`, `distances`) VALUES (?, ?, ?, 1)', [$sportId, $accountId, 'Test <sport>']);
        $this->connection->executeStatement('INSERT INTO `custom_type` (`id`, `accountid`, `sportid`, `name`, `abbr`) VALUES (?, ?, ?, ?, ?)', [$firstTypeId, $accountId, $sportId, 'Type A', 'A']);
        $this->connection->executeStatement('INSERT INTO `custom_type` (`id`, `accountid`, `sportid`, `name`, `abbr`) VALUES (?, ?, ?, ?, ?)', [$secondTypeId, $accountId, $sportId, 'Type B', 'A']);

        $this->connection->executeStatement('INSERT INTO custom_training (accountid, sportid, typeid, time, s, distance, trimp) VALUES (?, ?, ?, ?, 3600, 10, ?)', [$accountId, $sportId, $firstTypeId, $time, 30]);
        $this->connection->executeStatement('INSERT INTO custom_training (accountid, sportid, typeid, time, s, distance, trimp) VALUES (?, ?, ?, ?, 3600, 10, ?)', [$accountId, $sportId, $secondTypeId, $time, 40]);

        $account = $this->createStub(Account::class);
        $account->method('getId')->willReturn($accountId);
        $repository = $this->createStub(TrainingRepository::class);
        $repository->method('getStartTime')->willReturn($time);
        $data = $this->factory($repository)->create($account, new InputBag([
            'type' => 'month',
            'y' => (string) $year,
            'sportid' => (string) $sportId,
            'group' => 'types',
            'analysis' => 'trimp',
        ]), '/plot');
        $spec = json_decode($data['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertArrayNotHasKey('minInterval', $spec['yAxes'][0]);
        $this->assertSame(['without', 'A', 'A (2)'], array_column($spec['series'], 'name'));
        $this->assertSame(array_fill(0, 3, 'activity-totals'), array_column($spec['series'], 'stack'));
        $this->assertEqualsWithDelta(70.0, $spec['yAxes'][0]['max'], PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(6.0, $spec['series'][0]['markings'][0]['from'], PHP_FLOAT_EPSILON);
        $this->assertSame([5, 0.0], $spec['series'][0]['data'][5]);
        $values = [$spec['series'][1]['data'][5][1], $spec['series'][2]['data'][5][1]];
        sort($values, SORT_NUMERIC);
        $this->assertSame([30.0, 40.0], $values);
        $this->assertContains('Test <sport>', $this->navigationLabels($data));
    }

    public function testMainSportGroupingCombinesAlternativeSportsWithoutIncludingAnotherAccount(): void
    {
        $year = 2026;
        $time = new DateTimeImmutable($year . '-06-15 12:00 UTC')->getTimestamp();
        $this->connection->executeStatement("INSERT INTO custom_sport (id, accountid, name, distances, is_main) VALUES (1, 1, 'Running', 1, 1), (2, 1, 'Cycling', 1, 0), (3, 1, 'Swimming', 1, 0), (4, 2, 'Foreign sport', 1, 1)");
        $this->connection->executeStatement('INSERT INTO custom_training (accountid, sportid, time, s, distance, trimp) VALUES (1, 1, ?, 3600, 10, 30), (1, 2, ?, 3600, 20, 40), (1, 3, ?, 3600, 2, 50), (2, 4, ?, 3600, 10, 200), (2, 1, ?, 3600, 10, 100)', [$time, $time, $time, $time, $time]);

        $account = $this->createStub(Account::class);
        $account->method('getId')->willReturn(1);
        $repository = $this->createStub(TrainingRepository::class);
        $repository->method('getStartTime')->willReturn($time);
        $factory = $this->factory($repository);
        $query = new InputBag([
            'y' => (string) $year,
            'sportid' => '1',
            'group' => 'sport',
            'analysis' => 'trimp',
        ]);

        $all = $factory->create($account, $query, '/plot');
        $spec = json_decode($all['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $series = array_column($spec['series'], 'data', 'name');
        $this->assertCount(3, $series);
        $this->assertSame([5, 30.0], $series['Running'][5]);
        $this->assertSame([5, 40.0], $series['Cycling'][5]);
        $this->assertSame([5, 50.0], $series['Swimming'][5]);
        $this->assertArrayNotHasKey('Foreign sport', $series);

        $query->set('group', 'mainsport');
        $main = $factory->create($account, $query, '/plot');
        $spec = json_decode($main['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $series = array_column($spec['series'], 'data', 'name');
        $this->assertCount(2, $series);
        $this->assertSame([5, 30.0], $series['Running'][5]);
        $this->assertSame([5, 90.0], $series['Alternative sports'][5]);
        $this->assertEqualsWithDelta(120.0, $spec['yAxes'][0]['max'], PHP_FLOAT_EPSILON);
        $this->assertStringContainsString('group=mainsport&', $this->navigationUrls($main));
        $this->assertNotContains('Foreign sport', $this->navigationLabels($main));
    }

    #[DataProvider('monthlyBoundaryProvider')]
    public function testMonthlyChartUsesTheAccountLocalDate(
        string $timezone,
        int $currentYear,
        float $firstOfSixMonths,
        float $lastMonth,
        float $firstOfTwelveMonths
    ): void {
        $this->connection->executeStatement("INSERT INTO custom_sport (id, accountid, name, distances) VALUES (1, 1, 'Running', 1)");

        $firstActivity = new DateTimeImmutable('2023-01-01 00:00 UTC')->getTimestamp();
        foreach ([
            [$firstActivity, 10.0],
            [new DateTimeImmutable('2023-02-01 00:00 UTC')->getTimestamp(), 2.0],
            [new DateTimeImmutable('2023-07-01 00:00 UTC')->getTimestamp(), 7.0],
            [new DateTimeImmutable('2023-12-31 23:59:59 UTC')->getTimestamp(), 12.0],
            [new DateTimeImmutable('2024-01-01 00:00 UTC')->getTimestamp(), 1.0],
        ] as [$time, $distance]) {
            $this->connection->executeStatement('INSERT INTO custom_training (accountid, sportid, time, s, distance) VALUES (1, 1, ?, 3600, ?)', [$time, $distance]);
        }

        $account = $this->createStub(Account::class);
        $account->method('getId')->willReturn(1);
        $account->method('getDateTimeZone')->willReturnCallback(static fn (): DateTimeZone => new DateTimeZone($timezone));
        $repository = $this->createStub(TrainingRepository::class);
        $repository->method('getStartTime')->willReturn($firstActivity);
        $factory = $this->factory($repository, clock: new MockClock('2023-12-31 12:30:00 UTC'));

        foreach ([
            ['last6months', 6, $firstOfSixMonths],
            ['last12months', 12, $firstOfTwelveMonths],
        ] as [$range, $count, $first]) {
            $data = $factory->create($account, new InputBag([
                'y' => $range,
                'sportid' => '1',
            ]), '/plot');
            $spec = json_decode($data['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
            $this->assertCount($count, $spec['xAxis']['categories']);
            $this->assertSame([0, $first], $spec['series'][0]['data'][0]);
            $this->assertSame([$count - 1, $lastMonth], $spec['series'][0]['data'][$count - 1]);
            $this->assertContains((string) $currentYear, $this->navigationLabels($data));
            $this->assertNotContains((string) ($currentYear + 1), $this->navigationLabels($data));
        }

        $future = $factory->create($account, new InputBag([
            'y' => (string) ($currentYear + 1),
            'sportid' => '1',
        ]), '/plot');
        $this->assertNull($future['chart']);
    }

    /**
     * @return iterable<string, array{string, int, float, float, float}>
     */
    public static function monthlyBoundaryProvider(): iterable
    {
        yield 'Auckland is already in January' => ['Pacific/Auckland', 2024, 0.0, 1.0, 2.0];
        yield 'Los Angeles is still in December' => ['America/Los_Angeles', 2023, 7.0, 12.0, 10.0];
    }

    #[DataProvider('weeklyBoundaryProvider')]
    public function testWeeklyChartUsesTheAccountLocalDateAndWeekStart(string $timezone, int $weekStart, int $currentYear, float $lastTotal): void
    {
        $this->connection->executeStatement("INSERT INTO custom_sport (id, accountid, name, distances) VALUES (1, 1, 'Running', 1)");
        $firstActivity = new DateTimeImmutable('2023-12-24 23:59:59 UTC')->getTimestamp();
        foreach ([
            [$firstActivity, 1.0],
            [new DateTimeImmutable('2023-12-25 00:00 UTC')->getTimestamp(), 2.0],
            [new DateTimeImmutable('2023-12-30 23:59:59 UTC')->getTimestamp(), 3.0],
            [new DateTimeImmutable('2023-12-31 00:00 UTC')->getTimestamp(), 4.0],
            [new DateTimeImmutable('2024-01-01 00:00 UTC')->getTimestamp(), 5.0],
            [new DateTimeImmutable('2024-01-07 00:00 UTC')->getTimestamp(), 6.0],
        ] as [$time, $distance]) {
            $this->connection->executeStatement('INSERT INTO custom_training (accountid, sportid, time, s, distance) VALUES (1, 1, ?, 3600, ?)', [$time, $distance]);
        }
        $this->connection->executeStatement('INSERT INTO custom_training (accountid, sportid, time, s, distance, is_public) VALUES (1, 1, ?, 3600, 100, 0)', [new DateTimeImmutable('2023-12-31 00:00 UTC')->getTimestamp()]);

        $account = $this->createStub(Account::class);
        $account->method('getId')->willReturn(1);
        $account->method('getDateTimeZone')->willReturnCallback(static fn (): DateTimeZone => new DateTimeZone($timezone));
        $repository = $this->createMock(TrainingRepository::class);
        $repository->expects($this->exactly(2))->method('getStartTime')->with($account, true)->willReturn($firstActivity);
        $factory = $this->factory($repository, [
            'general.WEEK_START' => (string) $weekStart,
        ], new MockClock('2023-12-31 12:30:00 UTC'));

        foreach ([
            ['last6months', 26],
            ['last12months', 52],
        ] as [$range, $count]) {
            $data = $factory->create($account, new InputBag([
                'type' => 'week',
                'y' => $range,
                'sportid' => '1',
            ]), '/plot', isShared: true);
            $spec = json_decode($data['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
            $this->assertCount($count, $spec['xAxis']['categories']);
            $this->assertSame([$count - 1, $lastTotal], $spec['series'][0]['data'][$count - 1]);
            $this->assertContains((string) $currentYear, $this->navigationLabels($data));
            $this->assertNotContains((string) ($currentYear + 1), $this->navigationLabels($data));
        }
    }

    /**
     * @return iterable<string, array{string, int, int, float}>
     */
    public static function weeklyBoundaryProvider(): iterable
    {
        yield 'Auckland Monday' => ['Pacific/Auckland', WeekStart::MONDAY, 2024, 11.0];
        yield 'Los Angeles Monday' => ['America/Los_Angeles', WeekStart::MONDAY, 2023, 9.0];
        yield 'Auckland Sunday' => ['Pacific/Auckland', WeekStart::SUNDAY, 2024, 9.0];
        yield 'Los Angeles Sunday' => ['America/Los_Angeles', WeekStart::SUNDAY, 2024, 9.0];
    }

    public function testWeek53UsesTheConfiguredWeekStart(): void
    {
        $now = new DateTimeImmutable('2021-01-03T12:00:00+00:00');
        $monday = new WeekStart(new FakeTranslator(), WeekStart::MONDAY);
        $sunday = new WeekStart(new FakeTranslator(), WeekStart::SUNDAY);
        $iso = SumChartRange::forWeeks('2020', $now, $monday);
        $shifted = SumChartRange::forWeeks('2020', $now, $sunday);

        $this->assertSame(53, $iso->count());
        $this->assertSame(new DateTimeImmutable('2020-12-28 00:00 UTC')->getTimestamp(), $iso->starts()[52]);
        $this->assertSame(new DateTimeImmutable('2021-01-04 00:00 UTC')->getTimestamp(), $iso->end());
        $this->assertSame(53, $shifted->count());
        $this->assertSame(new DateTimeImmutable('2020-12-27 00:00 UTC')->getTimestamp(), $shifted->starts()[52]);
        $this->assertSame(new DateTimeImmutable('2021-01-03 00:00 UTC')->getTimestamp(), $shifted->end());
        $this->assertSame(52, SumChartRange::forWeeks('last12months', $now, $monday)->count());
    }

    public function testRacesAndTrainingUseDifferentThemeColors(): void
    {
        $time = new DateTimeImmutable('2026-06-15 12:00 UTC')->getTimestamp();
        $this->connection->executeStatement("INSERT INTO custom_sport (id, accountid, name, distances) VALUES (5, 1, 'Running', 1)");
        $this->connection->executeStatement('INSERT INTO custom_training (id, accountid, sportid, time, s, distance) VALUES (1, 1, 5, ?, 3600, 10), (2, 1, 5, ?, 7200, 21.1)', [$time, $time]);
        $this->connection->executeStatement('INSERT INTO custom_raceresult (accountid, activity_id, official_time) VALUES (1, 2, 7200)');
        $account = $this->createStub(Account::class);
        $account->method('getId')->willReturn(1);
        $repository = $this->createStub(TrainingRepository::class);
        $repository->method('getStartTime')->willReturn($time);

        $data = $this->factory($repository)->create($account, new InputBag([
            'y' => '2026',
            'sportid' => '5',
        ]), '/plot');
        $specification = json_decode($data['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame([
            'Races' => 'chart-2',
            'Training' => 'chart-1',
        ], array_column($specification['series'], 'color', 'name'));
    }

    public function testRollingMonthsIncludeTheCurrentMonth(): void
    {
        $now = new DateTimeImmutable('2021-01-03T12:00:00+00:00');
        $range = SumChartRange::forMonths('last6months', $now);

        $this->assertSame(6, $range->count());
        $this->assertSame(new DateTimeImmutable('2020-08-01 00:00 UTC')->getTimestamp(), $range->start());
        $this->assertSame(new DateTimeImmutable('2021-02-01 00:00 UTC')->getTimestamp(), $range->end());
    }

    public function testPublicChartsExcludePrivateActivitiesFromTotalsAndUnitSelection(): void
    {
        $year = 2026;
        $time = new DateTimeImmutable($year . '-06-15 12:00 UTC')->getTimestamp();
        $this->connection->executeStatement("INSERT INTO custom_sport VALUES (1, 1, 'Running', 1, 1, ?)", [InternalSport::Running->value]);
        $this->connection->executeStatement('INSERT INTO custom_training (accountid, sportid, time, s, distance, is_public) VALUES (1, 1, ?, 3600, 12, 1), (1, 1, ?, 7200, 0, 0)', [$time, $time]);

        $account = $this->createStub(Account::class);
        $account->method('getId')->willReturn(1);
        $repository = $this->createMock(TrainingRepository::class);
        $repository->expects($this->once())->method('getStartTime')->with($account, true)->willReturn($time);
        $query = new InputBag([
            'y' => (string) $year,
            'sportid' => '1',
        ]);
        $data = $this->factory($repository)->create($account, $query, '/plot', isShared: true);
        $spec = json_decode($data['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('km', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertSame([5, 12.0], $spec['series'][0]['data'][5]);
        $this->assertCount(1, $spec['series'][0]['markings']);
        $this->assertFalse($data['shows_target']);

        $allRepository = $this->createMock(TrainingRepository::class);
        $allRepository->expects($this->once())->method('getStartTime')->with($account, false)->willReturn($time);
        $data = $this->factory($allRepository, [
            'privacy.TRAINING_LIST_ALL' => 'true',
        ])->create($account, $query, '/plot', isShared: true);
        $spec = json_decode($data['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('h', $spec['yAxes'][0]['formatter']['unit']);
        $this->assertSame([5, 3.0], $spec['series'][0]['data'][5]);
    }

    public function testWeeklyChartIncludesFirstActivityInPreviousIsoYear(): void
    {
        $time = new DateTimeImmutable('2021-01-01 12:00 UTC')->getTimestamp();
        $this->connection->executeStatement("INSERT INTO custom_sport VALUES (1, 1, 'Running', 1, 1, ?)", [InternalSport::Running->value]);
        $this->connection->executeStatement('INSERT INTO custom_training (accountid, sportid, time, s, distance) VALUES (1, 1, ?, 3600, 12)', [$time]);

        $account = $this->createStub(Account::class);
        $account->method('getId')->willReturn(1);
        $repository = $this->createStub(TrainingRepository::class);
        $repository->method('getStartTime')->willReturn($time);
        $data = $this->factory($repository, [
            'general.WEEK_START' => '1',
            'vo2max.VO2MAX_MANUAL_VALUE' => '45',
        ])->create($account, new InputBag([
            'type' => 'week',
            'y' => '2020',
            'sportid' => '1',
        ]), '/plot');
        $spec = json_decode($data['chart']['specification'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertCount(53, $spec['xAxis']['categories']);
        $this->assertSame([52, 12.0], $spec['series'][0]['data'][52]);
        $this->assertStringContainsString('y=2020&', $this->navigationUrls($data));
        $shape = new MarathonShape(45.0, new RunalyzeConfigurationList(new FakeTranslator())->getBasicEndurance());
        $this->assertEqualsWithDelta(round($shape->getTargetForWeeklyMileage()), $spec['series'][0]['markings'][1]['from'], PHP_FLOAT_EPSILON);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function navigationUrls(array $data): string
    {
        return implode("\n", array_column(array_merge(...array_column($data['navigation_menus'], 'links')), 'url'));
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return list<string>
     */
    private function navigationLabels(array $data): array
    {
        return array_column(array_merge(...array_column($data['navigation_menus'], 'links')), 'label');
    }
}
