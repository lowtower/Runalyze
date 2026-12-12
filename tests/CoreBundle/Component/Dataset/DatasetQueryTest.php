<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Dataset;

use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetConfiguration;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetQuery;
use Runalyze\Dataset\Keys;
use Runalyze\Dataset\Keys\Pace;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('requiresKernel')]
#[Group('requiresDoctrine')]
#[Group('dependsOnOldDatabase')]
final class DatasetQueryTest extends KernelTestCase
{
    private const int ACCOUNT_ID = 1;

    private const int SPORT_ID = 650001;

    private const int FOREIGN_SPORT_ID = 650002;

    private const int EMPTY_SPORT_ID = 650003;

    private const int START = 1704067200;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        $connection = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $this->assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();

        foreach ([
            [self::SPORT_ID, self::ACCOUNT_ID, 'Running', 1],
            [self::FOREIGN_SPORT_ID, 0, 'Foreign sport', 1],
            [self::EMPTY_SPORT_ID, self::ACCOUNT_ID, 'Empty sport', 0],
        ] as $row) {
            $this->connection->executeStatement('INSERT INTO ' . PREFIX . 'sport (id, accountid, name, short) VALUES (?, ?, ?, ?)', $row);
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
        $this->insertActivity(0, self::START + 120, 900, 3.0, true);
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
            [650013, 0, self::FOREIGN_SPORT_ID, 'Foreign', 1],
        ] as $row) {
            $this->connection->executeStatement('INSERT INTO ' . PREFIX . 'type (id, accountid, sportid, name, short) VALUES (?, ?, ?, ?, ?)', $row);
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

    public function testTimerangeGroupingUsesBoundPeriodsAndPreservesLegacyOffset(): void
    {
        $this->insertActivity(self::ACCOUNT_ID, self::START - 11, 100, 1.0, true);
        $this->insertActivity(self::ACCOUNT_ID, self::START - 10, 200, 1.0, true);
        $this->insertActivity(self::ACCOUNT_ID, self::START + 86400, 300, 1.0, true);

        $summary = $this->query()->fetchSummaryForTimerange(self::SPORT_ID, 86400, self::START, self::START + 172800);

        $this->assertSame([1, 2], array_map(intval(...), array_column($summary, 'timerange')));
        $this->assertSame([300.0, 200.0], array_map(floatval(...), array_column($summary, 's')));
    }

    public function testInvalidTimerangeIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->query()->fetchSummaryForTimerange(self::SPORT_ID, 0);
    }

    private function query(bool $elevationCorrection = false): DatasetQuery
    {
        $translator = new FakeTranslator();
        $configuration = DatasetConfiguration::fromRows([
            [
                'keyid' => Keys::DURATION,
                'active' => 1,
                'style' => '',
                'privacy' => 1,
            ],
            [
                'keyid' => Keys::DISTANCE,
                'active' => 1,
                'style' => '',
                'privacy' => 1,
            ],
            [
                'keyid' => Keys::VO2MAX_VALUE,
                'active' => 1,
                'style' => '',
                'privacy' => 1,
            ],
        ], $translator);

        return new DatasetQuery($this->connection, $configuration, self::ACCOUNT_ID, $translator, PREFIX, $elevationCorrection);
    }

    private function insertActivity(int $accountId, int $time, int $duration, float $distance, bool $public, int $useVO2max = 1): int
    {
        $this->connection->executeStatement(
            'INSERT INTO ' . PREFIX . 'training (accountid, sportid, time, s, distance, is_public, vo2max, vo2max_with_elevation, use_vo2max) VALUES (?, ?, ?, ?, ?, ?, 40, 50, ?)',
            [$accountId, self::SPORT_ID, $time, $duration, $distance, (int) $public, $useVO2max]
        );

        return (int) $this->connection->lastInsertId();
    }
}
