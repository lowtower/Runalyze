<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Dataset;

use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Component\Dataset\Column\Pace;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetConfiguration;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetKey;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetQuery;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('requiresKernel')]
#[Group('requiresDoctrine')]
#[Group('dependsOnOldDatabase')]
final class DatasetQueryTest extends KernelTestCase
{
    private const int ACCOUNT_ID = 650004;

    private const int FOREIGN_ACCOUNT_ID = 650005;

    private const int SPORT_ID = 650001;

    private const int FOREIGN_SPORT_ID = 650002;

    private const int EMPTY_SPORT_ID = 650003;

    private const int START = 1704067200;

    private Connection $connection;

    private string $databasePrefix;

    protected function setUp(): void
    {
        parent::setUp();

        $this->databasePrefix = (string) self::getContainer()->getParameter('database_prefix.unittest');

        $connection = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $this->assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();

        foreach ([self::ACCOUNT_ID, self::FOREIGN_ACCOUNT_ID] as $accountId) {
            $this->connection->insert($this->databasePrefix . 'account', [
                'id' => $accountId,
                'username' => 'dataset-query-' . $accountId,
                'mail' => 'dataset-query-' . $accountId . '@example.test',
            ]);
        }

        foreach ([
            [self::SPORT_ID, self::ACCOUNT_ID, 'Running', 1],
            [self::FOREIGN_SPORT_ID, self::FOREIGN_ACCOUNT_ID, 'Foreign sport', 1],
            [self::EMPTY_SPORT_ID, self::ACCOUNT_ID, 'Empty sport', 0],
        ] as $row) {
            $this->connection->executeStatement('INSERT INTO ' . $this->databasePrefix . 'sport (id, accountid, name, short) VALUES (?, ?, ?, ?)', $row);
        }
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->connection) && $this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
        } finally {
            parent::tearDown();
        }
    }

    public function testActivitiesAndSummariesRespectTheOwnerPrivacyAndTimeRange(): void
    {
        $publicId = $this->insertActivity(self::ACCOUNT_ID, self::START, 300, 2.0, true);
        $privateId = $this->insertActivity(self::ACCOUNT_ID, self::START + 60, 600, 0.0, false);
        $this->insertActivity(self::FOREIGN_ACCOUNT_ID, self::START + 120, 900, 3.0, true);
        $this->insertActivity(self::ACCOUNT_ID, self::START + 86400, 1200, 4.0, true);
        $query = $this->query();
        $end = self::START + 86399;

        $this->assertSame([$publicId, $privateId], array_map(intval(...), array_column($query->fetchActivities(self::START, $end, self::SPORT_ID), 'id')));
        $summary = $query->fetchSummaryForSport(self::SPORT_ID, self::START, $end);
        $this->assertIsArray($summary);
        $this->assertSame(2, (int) $summary['num']);
        $this->assertEqualsWithDelta(900.0, (float) $summary['s'], PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(300.0, (float) $summary[Pace::DURATION_SUM_WITH_DISTANCE_KEY], PHP_FLOAT_EPSILON);

        $query->showOnlyPublicActivities();
        $this->assertSame([$publicId], array_map(intval(...), array_column($query->fetchActivities(self::START, $end, self::SPORT_ID), 'id')));
        $summaries = $query->fetchSummaryForAllSport(self::START, $end, self::SPORT_ID);
        $this->assertCount(1, $summaries);
        $this->assertSame(1, (int) $summaries[0]['num']);
        $this->assertEqualsWithDelta(300.0, (float) $summaries[0]['s'], PHP_FLOAT_EPSILON);
        $this->assertFalse($query->fetchSummaryForSport(self::EMPTY_SPORT_ID, self::START, $end));

        $query->showOnlyPublicActivities(false);
        $this->assertCount(2, $query->fetchActivities(self::START, $end, self::SPORT_ID));
    }

    public function testSelectedSportAndShortModesCannotExposeAnotherAccountsMetadata(): void
    {
        $this->insertActivity(self::ACCOUNT_ID, self::START, 300, 2.0, true);
        $query = $this->query();
        $end = self::START + 86399;

        $this->assertSame([self::SPORT_ID], array_map(intval(...), array_column($query->fetchActivitySports(self::START, $end, self::FOREIGN_SPORT_ID), 'id')));
        $this->assertSame([self::SPORT_ID, self::EMPTY_SPORT_ID], array_map(intval(...), array_column($query->fetchActivitySports(self::START, $end, self::EMPTY_SPORT_ID), 'id')));
        $shortIds = $query->fetchShortSportIds();
        $this->assertContains(self::SPORT_ID, $shortIds);
        $this->assertNotContains(self::FOREIGN_SPORT_ID, $shortIds);
        $this->assertNotContains(self::EMPTY_SPORT_ID, $shortIds);

        foreach ([
            [650011, self::ACCOUNT_ID, self::SPORT_ID, 'Short', 1],
            [650012, self::ACCOUNT_ID, self::SPORT_ID, 'Full', 0],
            [650013, self::FOREIGN_ACCOUNT_ID, self::FOREIGN_SPORT_ID, 'Foreign', 1],
        ] as $row) {
            $this->connection->executeStatement('INSERT INTO ' . $this->databasePrefix . 'type (id, accountid, sportid, name, short) VALUES (?, ?, ?, ?, ?)', $row);
        }

        $this->assertContains(650011, $query->fetchShortTypeIds(true));
        $this->assertNotContains(650013, $query->fetchShortTypeIds(true));
        $this->assertContains(650012, $query->fetchShortTypeIds(false));
    }

    public function testVO2maxSummaryUsesExplicitElevationCorrection(): void
    {
        $this->insertActivity(self::ACCOUNT_ID, self::START, 300, 2.0, true);
        $this->insertActivity(self::ACCOUNT_ID, self::START + 60, 300, 2.0, true, 0);
        $end = self::START + 86399;

        $raw = $this->query()->fetchSummaryForSport(self::SPORT_ID, self::START, $end);
        $corrected = $this->query(true)->fetchSummaryForSport(self::SPORT_ID, self::START, $end);

        $this->assertIsArray($raw);
        $this->assertIsArray($corrected);
        $this->assertEqualsWithDelta(40.0, (float) $raw['vo2max'], PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(50.0, (float) $corrected['vo2max_with_elevation'], PHP_FLOAT_EPSILON);
    }

    public function testActivitiesAndSummariesIncludeExactlyTheRequestedPeriod(): void
    {
        $end = self::START + 86399;
        $this->insertActivity(self::ACCOUNT_ID, self::START - 1, 100, 1.0, true);
        $firstId = $this->insertActivity(self::ACCOUNT_ID, self::START, 200, 1.0, true);
        $lastId = $this->insertActivity(self::ACCOUNT_ID, $end, 300, 1.0, true);
        $this->insertActivity(self::ACCOUNT_ID, $end + 1, 400, 1.0, true);

        $query = $this->query();
        $summary = $query->fetchSummaryForSport(self::SPORT_ID, self::START, $end);

        $this->assertSame([$firstId, $lastId], array_map(intval(...), array_column($query->fetchActivities(self::START, $end, self::SPORT_ID), 'id')));
        $this->assertIsArray($summary);
        $this->assertEqualsWithDelta(500.0, (float) $summary['s'], PHP_FLOAT_EPSILON);
    }

    public function testTimerangeGroupingUsesBoundPeriods(): void
    {
        $this->insertActivity(self::ACCOUNT_ID, self::START - 1, 100, 1.0, true);
        $this->insertActivity(self::ACCOUNT_ID, self::START, 200, 1.0, true);
        $this->insertActivity(self::ACCOUNT_ID, self::START + 86400, 300, 1.0, true);

        $summary = $this->query()->fetchSummaryForTimerange(self::SPORT_ID, 86400, self::START, self::START + 172800);

        $this->assertSame([1, 2], array_map(intval(...), array_column($summary, 'timerange')));
        $this->assertSame([300.0, 200.0], array_map(floatval(...), array_column($summary, 's')));
    }

    public function testDefaultConfigurationQueriesExecuteAgainstTheDatabase(): void
    {
        $id = $this->insertActivity(self::ACCOUNT_ID, self::START, 300, 2.0, true);
        $translator = new FakeTranslator();
        $configuration = DatasetConfiguration::fromRows([], $translator);

        $query = new DatasetQuery($this->connection, $configuration, self::ACCOUNT_ID, $translator, $this->databasePrefix, false);
        $end = self::START + 86400;

        $this->assertSame([$id], array_map(intval(...), array_column($query->fetchActivities(self::START, $end, self::SPORT_ID), 'id')));
        $this->assertSame([self::SPORT_ID], array_map(intval(...), array_column($query->fetchActivitySports(self::START, $end, self::SPORT_ID), 'id')));
        $this->assertIsArray($query->fetchSummaryForSport(self::SPORT_ID, self::START, $end));
        $this->assertCount(1, $query->fetchSummaryForTimerange(self::SPORT_ID, 604800, self::START, $end));

        foreach ([$query->queryToSelectAllKeys(), $query->queryToSelectActiveKeys()] as $columns) {
            $row = $this->connection->fetchAssociative('SELECT ' . $columns . ' FROM ' . $this->databasePrefix . 'training AS t WHERE t.id = :id AND t.accountid = :accountId', [
                'id' => $id,
                'accountId' => self::ACCOUNT_ID,
            ]);
            $this->assertIsArray($row);
            $this->assertEqualsWithDelta(300.0, (float) $row['s'], PHP_FLOAT_EPSILON);
        }
    }

    public function testAggregatesActivitiesSeparatelyForEachOwnedSport(): void
    {
        $this->insertActivity(self::ACCOUNT_ID, self::START, 100, 1.0, true);
        $this->insertActivity(self::ACCOUNT_ID, self::START + 60, 200, 1.0, true, sportId: self::EMPTY_SPORT_ID);
        $this->insertActivity(self::ACCOUNT_ID, self::START + 120, 123, 1.0, true, sportId: self::EMPTY_SPORT_ID);
        $this->insertActivity(self::FOREIGN_ACCOUNT_ID, self::START, 500, 1.0, true, sportId: self::FOREIGN_SPORT_ID);

        $query = $this->query();
        $end = self::START + 86400;
        $summaries = $query->fetchSummaryForAllSport(self::START, $end);
        $this->assertCount(2, $summaries);

        $first = $query->fetchSummaryForSport(self::SPORT_ID, self::START, $end);
        $second = $query->fetchSummaryForSport(self::EMPTY_SPORT_ID, self::START, $end);
        $this->assertIsArray($first);
        $this->assertIsArray($second);
        $this->assertSame(1, (int) $first['num']);
        $this->assertSame(2, (int) $second['num']);
        $this->assertEqualsWithDelta(100.0, (float) $first['s'], PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta(323.0, (float) $second['s'], PHP_FLOAT_EPSILON);
        $this->assertFalse($query->fetchSummaryForSport(self::FOREIGN_SPORT_ID, self::START, $end));
    }

    public function testWeeklySummaryGroupsActivitiesOfTheSelectedSport(): void
    {
        $end = self::START + 14 * 86400;
        $this->insertActivity(self::ACCOUNT_ID, $end - 86400, 100, 1.0, true);
        $this->insertActivity(self::ACCOUNT_ID, $end - 5 * 86400, 200, 1.0, true);
        $this->insertActivity(self::ACCOUNT_ID, $end - 5 * 86400, 123, 1.0, true, sportId: self::EMPTY_SPORT_ID);
        $this->insertActivity(self::ACCOUNT_ID, $end - 9 * 86400, 500, 1.0, true);

        $summary = $this->query()->fetchSummaryForTimerange(self::SPORT_ID, 604800, self::START, $end);

        $this->assertSame([0, 1], array_map(intval(...), array_column($summary, 'timerange')));
        $this->assertSame([300.0, 500.0], array_map(floatval(...), array_column($summary, 's')));
    }

    public function testMonthlySummaryGroupsCalendarMonthsAcrossTheYearBoundary(): void
    {
        $this->insertActivity(self::ACCOUNT_ID, self::START + 43200, 100, 1.0, true);
        $this->insertActivity(self::ACCOUNT_ID, self::START + 5 * 86400 + 43200, 200, 1.0, true);
        $this->insertActivity(self::ACCOUNT_ID, self::START + 43200, 123, 1.0, true, sportId: self::EMPTY_SPORT_ID);
        $this->insertActivity(self::ACCOUNT_ID, self::START - 43200, 500, 1.0, true);

        $summary = $this->query()->fetchSummaryForTimerange(self::SPORT_ID, DatasetQuery::MONTH_TIMERANGE, self::START - 31 * 86400, self::START + 15 * 86400);

        $this->assertSame([0, 1], array_map(intval(...), array_column($summary, 'timerange')));
        $this->assertSame([300.0, 500.0], array_map(floatval(...), array_column($summary, 's')));
    }

    public function testYearlySummaryGroupsDifferentMonthsOfTheSameYear(): void
    {
        $this->insertActivity(self::ACCOUNT_ID, self::START + 43200, 100, 1.0, true);
        $this->insertActivity(self::ACCOUNT_ID, self::START + 45 * 86400 + 43200, 200, 1.0, true);
        $this->insertActivity(self::ACCOUNT_ID, self::START - 43200, 123, 1.0, true, sportId: self::EMPTY_SPORT_ID);
        $this->insertActivity(self::ACCOUNT_ID, self::START - 43200, 500, 1.0, true);

        $summary = $this->query()->fetchSummaryForTimerange(self::SPORT_ID, DatasetQuery::YEAR_TIMERANGE, self::START - 366 * 86400, self::START + 90 * 86400);

        $this->assertSame([0, 1], array_map(intval(...), array_column($summary, 'timerange')));
        $this->assertSame([300.0, 500.0], array_map(floatval(...), array_column($summary, 's')));
    }

    public function testInvalidTimerangeIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->query()->fetchSummaryForTimerange(self::SPORT_ID, 0, self::START, self::START + 86400);
    }

    private function query(bool $elevationCorrection = false): DatasetQuery
    {
        $translator = new FakeTranslator();
        $configuration = DatasetConfiguration::fromRows([
            [
                'keyid' => DatasetKey::Duration->value,
                'active' => 1,
                'style' => '',
                'privacy' => 1,
            ],
            [
                'keyid' => DatasetKey::Distance->value,
                'active' => 1,
                'style' => '',
                'privacy' => 1,
            ],
            [
                'keyid' => DatasetKey::VO2maxValue->value,
                'active' => 1,
                'style' => '',
                'privacy' => 1,
            ],
        ], $translator);

        return new DatasetQuery($this->connection, $configuration, self::ACCOUNT_ID, $translator, $this->databasePrefix, $elevationCorrection);
    }

    private function insertActivity(int $accountId, int $time, int $duration, float $distance, bool $public, int $useVO2max = 1, int $sportId = self::SPORT_ID): int
    {
        $this->connection->executeStatement(
            'INSERT INTO ' . $this->databasePrefix . 'training (accountid, sportid, time, s, distance, is_public, vo2max, vo2max_with_elevation, use_vo2max) VALUES (?, ?, ?, ?, ?, ?, 40, 50, ?)',
            [$accountId, $sportId, $time, $duration, $distance, (int) $public, $useVO2max]
        );

        return (int) $this->connection->lastInsertId();
    }
}
