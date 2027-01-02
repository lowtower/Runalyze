<?php

declare(strict_types=1);

namespace App\Tests\Component\Tool\DatabaseCleanup;

use App\Component\Account\Athlete;
use App\Component\Account\Gender;
use App\Component\Activity\ActivityCalculator;
use App\Component\Activity\Tool\TrimpFormula;
use App\Component\Configuration\Parameter\ElevationMethod;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Running\DanielsGilbertFormula;
use App\Component\Tool\DatabaseCleanup\JobLoop;
use App\Tests\Fake\FakeTranslator;
use App\Tests\Fixture\MariaDbAccountFixture;
use Doctrine\DBAL\Connection;
use Override;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

#[\PHPUnit\Framework\Attributes\Group('dependsOn')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class JobLoopTest extends KernelTestCase
{
    private Connection $connection;

    private RunalyzeConfigurationList $configuration;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configuration = new RunalyzeConfigurationList(new FakeTranslator());

        $connection = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $this->assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();
        MariaDbAccountFixture::replaceLegacyAccounts($connection);
        $this->connection->executeStatement('DELETE FROM `runalyze_trackdata` WHERE accountid IN (0, 1)');
        $this->connection->executeStatement('DELETE FROM `runalyze_training` WHERE accountid IN (0, 1)');
        $this->connection->executeStatement('DELETE FROM `runalyze_route` WHERE accountid IN (0, 1)');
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

    public function testRouteLoopUsesExplicitTranslatorAndConfiguration(): void
    {
        $this->connection->executeStatement('INSERT INTO runalyze_route (id, accountid, elevations_original) VALUES (1, 0, ?)', ['100|105|100']);

        $this->configuration->set('activity-view.ELEVATION_METHOD', ElevationMethod::NONE);
        $this->configuration->set('activity-view.ELEVATION_TRESHOLD', '10');

        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')
            ->willReturnCallback(static fn (string $id): string => 'translated-' . $id);
        $job = new JobLoop([
            JobLoop::ELEVATION => true,
        ], $this->connection, 0, 'runalyze_', $translator, $this->configuration, Gender::None);
        $job->run();

        $this->assertSame(['translated-Elevations have been recalculated for 1 routes.'], $job->messages());
        $this->assertEquals([5, 5, 5], $this->connection->fetchNumeric('SELECT elevation, elevation_up, elevation_down FROM runalyze_route WHERE id = 1'));
    }

    public function testFailedActivityDoesNotPreventOtherUpdates(): void
    {
        $this->configuration->set('data.HF_MAX', '180');
        $this->configuration->set('data.HF_REST', '50');

        $runningSport = $this->configuration->getGeneral()->getRunningSport();
        $this->connection->executeStatement(
            'INSERT INTO runalyze_training (id, accountid, sportid, time, distance, s, pulse_avg, trimp) VALUES
                (1, 0, ?, 1477839906, 10, 3600, 150, 17),
                (2, 0, ?, 1477839906, 10, 3600, 150, 0),
                (3, 1, ?, 1477839906, 10, 3600, 150, 23)',
            [$runningSport, $runningSport, $runningSport]
        );

        $job = new class([
            JobLoop::TRIMP => true,
        ], $this->connection, 0, 'runalyze_', new FakeTranslator(), $this->configuration, Gender::Female) extends JobLoop {
            /**
             * @param array<string, mixed> $data
             * @throws RuntimeException
             */
            #[Override]
            protected function calculatorFor(array $data): ActivityCalculator
            {
                if ((int) $data['id'] === 1) {
                    throw new RuntimeException('Calculation of <i>TRIMP</i> failed.');
                }

                return parent::calculatorFor($data);
            }
        };
        $job->run();

        $this->assertSame([
            'There was a problem with activity 1. Error message: Calculation of <i>TRIMP</i> failed.',
            '1 activities have been updated.',
        ], $job->messages());

        $this->assertSame(17, (int) $this->connection->fetchOne('SELECT trimp FROM runalyze_training WHERE id = 1'));
        $this->assertGreaterThan(0, (int) $this->connection->fetchOne('SELECT trimp FROM runalyze_training WHERE id = 2'));
        $this->assertSame(23, (int) $this->connection->fetchOne('SELECT trimp FROM runalyze_training WHERE id = 3'));
    }

    public function testNoLoopForSingleActivity(): void
    {
        $this->connection->executeStatement(
            'INSERT INTO `runalyze_training` (`id`, `distance`, `s`, `pulse_avg`, `sportid`, `accountid`, `time`) '
            . 'VALUES (1, 10, 3600, 150, ' . $this->configuration->getGeneral()->getRunningSport() . ', 0, 1477839475)'
        );

        $Loop = new JobLoop([], $this->connection, 0, 'runalyze_', new FakeTranslator(), $this->configuration, Gender::None);
        $Loop->run();

        $data = $this->connection->executeQuery('SELECT * FROM `runalyze_training` WHERE `id`=1 LIMIT 1')
            ->fetchAssociative();
        $this->assertIsArray($data);
        $this->assertEquals(0, $data['elevation']);
        $this->assertEquals(0, $data['vo2max']);
        $this->assertEquals(0, $data['vo2max_by_time']);
        $this->assertEquals(0, $data['vo2max_with_elevation']);
        $this->assertEquals(0, $data['trimp']);
    }

    public function testCompleteLoopForSingleActivity(): void
    {
        $this->connection->executeStatement(
            'INSERT INTO `runalyze_training` (`id`, `distance`, `s`, `pulse_avg`, `sportid`, `accountid`, `time`) '
            . 'VALUES (1, 10, 3600, 150, ' . $this->configuration->getGeneral()->getRunningSport() . ', 0, 1477839906)'
        );

        $Loop = new JobLoop([
            JobLoop::ELEVATION => true,
            JobLoop::ELEVATION_OVERWRITE => true,
            JobLoop::VO2MAX => true,
            JobLoop::TRIMP => true,
        ], $this->connection, 0, 'runalyze_', new FakeTranslator(), $this->configuration, Gender::None);
        $Loop->run();

        $data = $this->connection->executeQuery('SELECT * FROM `runalyze_training` WHERE `id`=1 LIMIT 1')
            ->fetchAssociative();
        $this->assertIsArray($data);
        $this->assertNotEquals(0, $data['vo2max']);
        $this->assertNotEquals(0, $data['vo2max_by_time']);
        $this->assertNotEquals(0, $data['vo2max_with_elevation']);
        $this->assertNotEquals(0, $data['trimp']);
    }

    public function testOverwriteElevation(): void
    {
        $this->connection->executeStatement('INSERT INTO `runalyze_training` (`id`, `distance`, `s`, `elevation`, `routeid`, `accountid`, `sportid`, `time`) VALUES (1, 10, 3600, 42, 1, 0, ' . $this->configuration->getGeneral()->getRunningSport() . ', 1477839906)');
        $this->connection->executeStatement('INSERT INTO `runalyze_route` (`id`, `elevation`, `elevation_up`, `elevation_down`, `accountid`) VALUES (1, 123, 123, 123, 0)');

        $Loop = new JobLoop([
            JobLoop::ELEVATION => true,
            JobLoop::ELEVATION_OVERWRITE => true,
        ], $this->connection, 0, 'runalyze_', new FakeTranslator(), $this->configuration, Gender::None);
        $Loop->run();

        $this->assertEquals(123, $this->connection->executeQuery(
            'SELECT `elevation` FROM `runalyze_training` WHERE `id`=1 LIMIT 1'
        )->fetchOne());
    }

    public function testDontOverwriteElevation(): void
    {
        $this->connection->executeStatement('INSERT INTO `runalyze_training` (`id`, `distance`, `s`, `elevation`, `routeid`, `accountid`, `sportid`, `time`) VALUES (1, 10, 3600, 42, 1, 0, ' . $this->configuration->getGeneral()->getRunningSport() . ', 1477839906)');
        $this->connection->executeStatement('INSERT INTO `runalyze_route` (`id`, `elevation`, `elevation_up`, `elevation_down`, `accountid`) VALUES (1, 123, 123, 123, 0)');

        $Loop = new JobLoop([
            JobLoop::ELEVATION => true,
        ], $this->connection, 0, 'runalyze_', new FakeTranslator(), $this->configuration, Gender::None);
        $Loop->run();

        $this->assertEquals(42, $this->connection->executeQuery(
            'SELECT `elevation` FROM `runalyze_training` WHERE `id`=1 LIMIT 1'
        )->fetchOne());
    }

    public function testUsageOfCorrectElevation(): void
    {
        $this->connection->executeStatement(
            'INSERT INTO `runalyze_training` (`id`, `routeid`, `distance`, `s`, `pulse_avg`, `sportid`, `accountid`, `time`) '
            . 'VALUES (1, 2, 10, 3600, 150, ' . $this->configuration->getGeneral()->getRunningSport() . ', 0, 1477839906)'
        );
        $this->connection->executeStatement(
            'INSERT INTO `runalyze_training` (`id`, `routeid`, `distance`, `s`, `pulse_avg`, `sportid`, `accountid`, `time`) '
            . 'VALUES (2, 1, 10, 3600, 150, ' . $this->configuration->getGeneral()->getRunningSport() . ', 0, 1477839906)'
        );
        $this->connection->executeStatement('INSERT INTO `runalyze_route` (`id`, `elevations_corrected`, `accountid`) VALUES (1, "0|100", 0)');
        $this->connection->executeStatement('INSERT INTO `runalyze_route` (`id`, `elevations_corrected`, `accountid`) VALUES (2, "200|0", 0)');

        $Loop = new JobLoop([
            JobLoop::ELEVATION => true,
            JobLoop::ELEVATION_OVERWRITE => true,
            JobLoop::VO2MAX => true,
        ], $this->connection, 0, 'runalyze_', new FakeTranslator(), $this->configuration, Gender::None);
        $Loop->run();

        $DataDown = $this->connection->executeQuery('SELECT `elevation`, `vo2max`, `vo2max_with_elevation` FROM `runalyze_training` WHERE `id`=1 LIMIT 1')
            ->fetchAssociative();
        $this->assertIsArray($DataDown);
        $DataUp = $this->connection->executeQuery('SELECT `elevation`, `vo2max`, `vo2max_with_elevation` FROM `runalyze_training` WHERE `id`=2 LIMIT 1')
            ->fetchAssociative();
        $this->assertIsArray($DataUp);

        $this->assertEquals($DataUp['vo2max'], $DataDown['vo2max']);
        $this->assertEquals(100, $DataUp['elevation']);
        $this->assertEquals(200, $DataDown['elevation']);
        $this->assertGreaterThan($DataDown['vo2max_with_elevation'], $DataUp['vo2max_with_elevation']);
    }

    /**
     * @see https://github.com/Runalyze/Runalyze/issues/1970
     */
    public function testUsageOfCorrectElevationForVO2max(): void
    {
        $this->connection->executeStatement(
            'INSERT INTO `runalyze_training` (`id`, `routeid`, `distance`, `s`, `pulse_avg`, `sportid`, `accountid`, `time`) '
            . 'VALUES (1, 2, 10, 3600, 150, ' . $this->configuration->getGeneral()->getRunningSport() . ', 0, 1477839906)'
        );
        $this->connection->executeStatement(
            'INSERT INTO `runalyze_training` (`id`, `routeid`, `distance`, `s`, `pulse_avg`, `sportid`, `accountid`, `time`) '
            . 'VALUES (2, 1, 10, 3600, 150, ' . $this->configuration->getGeneral()->getRunningSport() . ', 0, 1477839906)'
        );
        $this->connection->executeStatement('INSERT INTO `runalyze_route` (`id`, `elevation`, `elevation_up`, `elevation_down`, `accountid`) VALUES (1, 200, 200, 0, 0)');
        $this->connection->executeStatement('INSERT INTO `runalyze_route` (`id`, `elevation`, `elevation_up`, `elevation_down`, `accountid`) VALUES (2, 200, 0, 200, 0)');

        $Loop = new JobLoop([
            JobLoop::VO2MAX => true,
        ], $this->connection, 0, 'runalyze_', new FakeTranslator(), $this->configuration, Gender::None);
        $Loop->run();

        $vo2maxElevationDown = $this->connection->executeQuery('SELECT `vo2max_with_elevation` FROM `runalyze_training` WHERE `id`=1 LIMIT 1')
            ->fetchOne();
        $vo2maxElevationUp = $this->connection->executeQuery('SELECT `vo2max_with_elevation` FROM `runalyze_training` WHERE `id`=2 LIMIT 1')
            ->fetchOne();

        $this->assertGreaterThan($vo2maxElevationDown, $vo2maxElevationUp);
    }

    public function testLoopIgnoresForeignRouteAndTrackdataAndDoesNotUpdateOtherAccounts(): void
    {
        $runningSport = $this->configuration->getGeneral()->getRunningSport();
        $this->connection->executeStatement('INSERT INTO runalyze_route (id, accountid, elevation, elevation_up, elevation_down) VALUES (1, 1, 999, 999, 999)');
        $this->connection->executeStatement('INSERT INTO runalyze_training (id, accountid, sportid, time, distance, s, pulse_avg, elevation, routeid, trimp) VALUES (1, 0, ?, 1477839906, 10, 3600, 150, 42, 1, 0), (2, 0, ?, 1477839906, 10, 3600, 150, 42, NULL, 0), (3, 1, ?, 1477839906, 10, 3600, 150, 123, 1, 17)', [$runningSport, $runningSport, $runningSport]);
        $this->connection->executeStatement('INSERT INTO runalyze_trackdata (accountid, activityid, time, heartrate) VALUES (1, 1, ?, ?)', ['0|1800|3600', '190|190|190']);

        $job = new JobLoop([
            JobLoop::ELEVATION => true,
            JobLoop::ELEVATION_OVERWRITE => true,
            JobLoop::TRIMP => true,
        ], $this->connection, 0, 'runalyze_', new FakeTranslator(), $this->configuration, Gender::None);
        $job->run();

        $rows = $this->connection->fetchAllAssociative('SELECT elevation, trimp FROM runalyze_training ORDER BY id');
        $this->assertCount(3, $rows);
        $this->assertSame(42, (int) $rows[0]['elevation']);
        $this->assertGreaterThan(0, (int) $rows[0]['trimp']);
        $this->assertSame((int) $rows[1]['trimp'], (int) $rows[0]['trimp']);
        $this->assertSame(123, (int) $rows[2]['elevation']);
        $this->assertSame(17, (int) $rows[2]['trimp']);
        $this->assertSame(999, (int) $this->connection->fetchOne('SELECT elevation FROM runalyze_route WHERE id = 1'));
    }

    public function testVO2maxUsesExplicitConfiguration(): void
    {
        $this->configuration->set('data.HF_MAX', '180');
        $this->configuration->set('vo2max.VO2MAX_CORRECTION_POSITIVE_ELEVATION', '4');
        $this->configuration->set('vo2max.VO2MAX_CORRECTION_NEGATIVE_ELEVATION', '-2');

        $this->connection->executeStatement('INSERT INTO runalyze_route (id, accountid, elevation, elevation_up, elevation_down) VALUES (1, 0, 100, 100, 50)');
        $this->connection->executeStatement(
            'INSERT INTO runalyze_training (id, accountid, sportid, time, distance, s, pulse_avg, routeid) VALUES (1, 0, ?, 1477839906, 10, 3600.75, 150, 1)',
            [$this->configuration->getGeneral()->getRunningSport()]
        );

        $formula = new DanielsGilbertFormula();
        $byTime = number_format($formula->estimateFromRaceResult(10.0, 3600), 2);
        $byHeartRate = number_format($formula->estimateFromHeartRate(10.0, 3600, 150 / 180), 2);
        $withElevation = number_format($formula->estimateFromHeartRate(10.3, 3600, 150 / 180), 2);

        $job = new JobLoop([
            JobLoop::VO2MAX => true,
        ], $this->connection, 0, 'runalyze_', new FakeTranslator(), $this->configuration, Gender::None);
        $job->run();

        $data = $this->connection->fetchAssociative('SELECT vo2max, vo2max_by_time, vo2max_with_elevation FROM runalyze_training WHERE id = 1');
        $this->assertIsArray($data);
        $this->assertEqualsWithDelta((float) $byHeartRate, (float) $data['vo2max'], PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta((float) $byTime, (float) $data['vo2max_by_time'], PHP_FLOAT_EPSILON);
        $this->assertEqualsWithDelta((float) $withElevation, (float) $data['vo2max_with_elevation'], PHP_FLOAT_EPSILON);
        $this->assertSame(['1 activities have been updated.'], $job->messages());
    }

    public function testTrimpUsesExplicitAthleteAndAccountScopedHeartRateFallbacks(): void
    {
        $this->configuration->set('data.HF_MAX', '180');
        $this->configuration->set('data.HF_REST', '50');

        $this->connection->executeStatement("INSERT INTO runalyze_sport (id, name, accountid, HFavg) VALUES (900001, 'Local sport', 0, 130), (900002, 'Foreign sport', 1, 170)");
        $this->connection->executeStatement("INSERT INTO runalyze_type (id, name, sportid, accountid, hr_avg) VALUES (900001, 'Local type', 900001, 0, 140), (900002, 'Foreign type', 900002, 1, 170)");
        $this->connection->executeStatement('INSERT INTO runalyze_training (id, accountid, sportid, typeid, time, s, pulse_avg, trimp) VALUES
            (1, 0, 900001, 900001, 1477839906, 3600.75, 150, 0),
            (2, 0, 900001, 900001, 1477839906, 3600.75, 150, 0),
            (3, 0, 900001, 900001, 1477839906, 3600.75, NULL, 0),
            (4, 0, 900001, NULL, 1477839906, 3600.75, NULL, 0),
            (5, 0, 900001, 900002, 1477839906, 3600.75, NULL, 0),
            (6, 0, 900002, NULL, 1477839906, 3600.75, NULL, 0),
            (7, 1, 900002, 900002, 1477839906, 3600.75, NULL, 17)');
        $this->connection->executeStatement('INSERT INTO runalyze_trackdata (accountid, activityid, time, heartrate) VALUES (0, 1, ?, ?)', ['0|1800|3600', '160|160|160']);

        $formula = new TrimpFormula(new Athlete(Gender::Female, 180, 50));
        $expected = [(int) round($formula->valueForTimeSeries([160, 160, 160], [0, 1800, 3600]))];

        foreach ([150, 140, 130, 0, 0] as $heartRate) {
            $expected[] = (int) round($formula->valueFor([
                $heartRate => 3600,
            ]));
        }

        $expected[] = 17;

        $job = new JobLoop([
            JobLoop::TRIMP => true,
        ], $this->connection, 0, 'runalyze_', new FakeTranslator(), $this->configuration, Gender::Female);
        $job->run();

        $this->assertSame($expected, array_map(intval(...), $this->connection->fetchFirstColumn('SELECT trimp FROM runalyze_training ORDER BY id')));
        $this->assertSame(['6 activities have been updated.'], $job->messages());
    }

    public function testIgnoreVO2maxForNotRunning(): void
    {
        $this->connection->executeStatement(
            'INSERT INTO `runalyze_training` (`id`, `distance`, `s`, `pulse_avg`, `sportid`, `accountid`, `time`) '
            . 'VALUES (1, 10, 3600, 150, ' . ($this->configuration->getGeneral()->getRunningSport() + 1) . ', 0, 1477839906)'
        );

        $Loop = new JobLoop([
            JobLoop::VO2MAX => true,
            JobLoop::TRIMP => true,
        ], $this->connection, 0, 'runalyze_', new FakeTranslator(), $this->configuration, Gender::None);
        $Loop->run();

        $data = $this->connection->executeQuery('SELECT * FROM `runalyze_training` WHERE `id`=1 LIMIT 1')
            ->fetchAssociative();
        $this->assertIsArray($data);
        $this->assertEquals(0, $data['vo2max']);
        $this->assertEquals(0, $data['vo2max_by_time']);
        $this->assertEquals(0, $data['vo2max_with_elevation']);
        $this->assertNotEquals(0, $data['trimp']);
    }

    public function testAllBatchesAreUpdated(): void
    {
        $numberOfActivities = JobLoop::BATCH_SIZE + 1;

        for ($id = 1; $id <= $numberOfActivities; ++$id) {
            $this->connection->executeStatement(
                'INSERT INTO runalyze_training (id, accountid, sportid, time, distance, s, pulse_avg, trimp) VALUES (?, 0, ?, 1477839906, 10, 3600, 150, 0)',
                [$id, $this->configuration->getGeneral()->getRunningSport()]
            );
        }

        $job = new JobLoop([
            JobLoop::TRIMP => true,
        ], $this->connection, 0, 'runalyze_', new FakeTranslator(), $this->configuration, Gender::Female);
        $job->run();

        $this->assertSame([$numberOfActivities . ' activities have been updated.'], $job->messages());
        $this->assertEquals(0, $this->connection->fetchOne('SELECT COUNT(*) FROM runalyze_training WHERE accountid = 0 AND trimp = 0'));
    }

    public function testMissingBestEffortsAreCalculatedForTheAccount(): void
    {
        $this->connection->executeStatement(
            'INSERT INTO runalyze_training (id, accountid, sportid, time, s, is_power_calculated) VALUES
                (1, 0, 1, 1477839906, 100, 0),
                (2, 0, 1, 1477839906, 100, 1),
                (3, 0, 1, 1477839906, 100, NULL),
                (4, 1, 1, 1477839906, 100, 0)'
        );

        foreach ([1, 2, 3, 4] as $activityId) {
            $this->connection->insert('runalyze_trackdata', [
                'activityid' => $activityId,
                'accountid' => $activityId === 4 ? 1 : 0,
                '`time`' => '0|50|100',
                'distance' => $activityId === 3 ? null : '0|0.2|0.4',
                'power' => $activityId === 3 ? null : '200|200|200',
                'pauses' => '[{"time":50,"duration":20}]',
            ]);
        }

        $this->assertSame(['Best efforts have been calculated for 2 activities.'], $this->messagesOf(JobLoop::BEST_EFFORTS));
        $this->assertEquals([
            [1, 'adjusted', 400, 120],
            [1, 'distance', 400, 120],
            [1, 'duration', 30, 120],
            [1, 'duration', 60, 200],
            [1, 'duration', 120, 400],
            [1, 'power', 30, 200],
            [1, 'power', 60, 166.67],
            [1, 'power', 120, 166.67],
            [2, 'adjusted', 400, 120],
            [2, 'distance', 400, 120],
            [2, 'duration', 30, 120],
            [2, 'duration', 60, 200],
            [2, 'duration', 120, 400],
        ], $this->connection->fetchAllNumeric('SELECT activity_id, type, length, value FROM runalyze_best_effort ORDER BY activity_id, type, length'));
        $this->assertSame(['Best efforts have been calculated for 0 activities.'], $this->messagesOf(JobLoop::BEST_EFFORTS));
    }

    public function testMissingHeartRateDistributionsAreCalculatedForTheAccount(): void
    {
        foreach ([1, 2, 3, 4] as $activityId) {
            $accountId = $activityId === 4 ? 1 : 0;
            $this->connection->insert('runalyze_training', [
                'id' => $activityId,
                'accountid' => $accountId,
                'sportid' => 1,
                '`time`' => 1477839906,
                's' => 100,
            ]);
            $this->connection->insert('runalyze_trackdata', [
                'activityid' => $activityId,
                'accountid' => $accountId,
                '`time`' => '0|50|100',
                'heartrate' => [
                    1 => '100|140|160',
                    2 => '0|0|0',
                    3 => null,
                    4 => '100|140|160',
                ][$activityId],
            ]);
        }

        $this->assertSame(['Heart rate distributions have been calculated for 2 activities.'], $this->messagesOf(JobLoop::HEART_RATE_DISTRIBUTIONS));
        $this->assertEquals([
            1 => '{"140":50,"160":50}',
            2 => '{}',
        ], $this->connection->fetchAllKeyValue('SELECT activity_id, seconds FROM runalyze_heart_rate_distribution ORDER BY activity_id'));
        $this->assertSame(['Heart rate distributions have been calculated for 0 activities.'], $this->messagesOf(JobLoop::HEART_RATE_DISTRIBUTIONS));
    }

    public function testMissingTilesAreCalculatedForTheAccount(): void
    {
        foreach ([
            [1, 0, 'u33db2kfq1q9|d|e', null],
            [2, 0, null, null],
            [3, 0, '7zzzzzzzzzzz', null],
            [4, 0, 'u33db2kfq1q9', '[1]'],
            [5, 1, 'u33db2kfq1q9', null],
        ] as [$id, $accountId, $geohashes, $tiles]) {
            $this->connection->insert('runalyze_route', [
                'id' => $id,
                'accountid' => $accountId,
                'geohashes' => $geohashes,
                'tiles' => $tiles,
            ]);
        }

        $this->assertSame(['Tiles have been calculated for 2 routes.'], $this->messagesOf(JobLoop::TILES));
        $this->assertSame([
            [1, '[9228298219]'],
            [2, null],
            [3, '[]'],
            [4, '[1]'],
            [5, null],
        ], $this->connection->fetchAllNumeric('SELECT id, tiles FROM runalyze_route WHERE id <= 5 ORDER BY id'));
        $this->assertSame(['Tiles have been calculated for 0 routes.'], $this->messagesOf(JobLoop::TILES));
    }

    /**
     * @return array<string>
     */
    private function messagesOf(string $job): array
    {
        $job = new JobLoop([
            $job => true,
        ], $this->connection, 0, 'runalyze_', new FakeTranslator(), $this->configuration, Gender::None);
        $job->run();

        return array_map(strval(...), $job->messages());
    }
}
