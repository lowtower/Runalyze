<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Tool\DatabaseCleanup;

use Doctrine\DBAL\Connection;
use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Category\ActivityView;
use Runalyze\Bundle\CoreBundle\Component\Tool\DatabaseCleanup\JobLoop;
use Runalyze\Bundle\CoreBundle\Services\LegacyCache;
use Runalyze\Configuration;
use Runalyze\Parameter\Application\ElevationMethod;
use Runalyze\Tests\Fake\FakeTranslator;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

#[\PHPUnit\Framework\Attributes\Group('dependsOn')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class JobLoopTest extends KernelTestCase
{
    private Connection $connection;

    private ActivityView $activityView;

    protected function setUp(): void
    {
        parent::setUp();

        $this->activityView = new ActivityView(new FakeTranslator());

        $connection = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $this->assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();
        $this->connection->executeStatement('DELETE FROM `runalyze_trackdata`');
        $this->connection->executeStatement('DELETE FROM `runalyze_training`');
        $this->connection->executeStatement('DELETE FROM `runalyze_route`');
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

    public function testRouteLoopUsesExplicitTranslatorAndConfigurationWithoutRegistry(): void
    {
        $this->connection->executeStatement('INSERT INTO runalyze_route (id, accountid, elevations_original) VALUES (1, 0, ?)', ['100|105|100']);

        $this->activityView->set('ELEVATION_METHOD', ElevationMethod::NONE);
        $this->activityView->set('ELEVATION_TRESHOLD', '10');

        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')
            ->willReturnCallback(static fn (string $id): string => 'translated-' . $id);
        $property = new ReflectionProperty(TranslatorRegistry::class, 'translator');
        $originalTranslator = $property->getValue();
        $property->setValue(null, null);

        try {
            $job = new JobLoop([
                JobLoop::ELEVATION => true,
            ], $this->connection, 0, 'runalyze_', 1, $translator, self::getContainer()->get(LegacyCache::class), $this->activityView);
            $job->run();

            $this->assertSame(['translated-Elevations have been recalculated for 1 routes.'], $job->messages());
            $this->assertEquals([5, 5, 5], $this->connection->fetchNumeric('SELECT elevation, elevation_up, elevation_down FROM runalyze_route WHERE id = 1'));
            $this->assertFalse(TranslatorRegistry::has());
        } finally {
            $property->setValue(null, $originalTranslator);
        }
    }

    public function testRouteOnlyCleanupInvalidatesTheExplicitAccount(): void
    {
        $cache = $this->createMock(LegacyCache::class);
        $cache->expects($this->once())->method('clearAccount')->with(1);

        $job = new JobLoop([
            JobLoop::ELEVATION => true,
        ], $this->connection, 1, 'runalyze_', 1, new FakeTranslator(), $cache, $this->activityView);
        $job->run();
    }

    public function testCombinedCleanupInvalidatesOnlyOnce(): void
    {
        $cache = $this->createMock(LegacyCache::class);
        $cache->expects($this->once())->method('clearAccount')->with(0);

        $job = new JobLoop([
            JobLoop::ELEVATION => true,
            JobLoop::TRIMP => true,
        ], $this->connection, 0, 'runalyze_', 1, new FakeTranslator(), $cache, $this->activityView);
        $job->run();
    }

    public function testNoLoopForSingleActivity(): void
    {
        $this->connection->executeStatement(
            'INSERT INTO `runalyze_training` (`id`, `distance`, `s`, `pulse_avg`, `sportid`, `accountid`, `time`) '
            . 'VALUES (1, 10, 3600, 150, ' . Configuration::General(new FakeTranslator())->runningSport() . ', 0, 1477839475)'
        );

        $cache = $this->createMock(LegacyCache::class);
        $cache->expects($this->never())->method('clearAccount');

        $Loop = new JobLoop([], $this->connection, 0, 'runalyze_', Configuration::General(new FakeTranslator())->runningSport(), new FakeTranslator(), $cache, $this->activityView);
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
            . 'VALUES (1, 10, 3600, 150, ' . Configuration::General(new FakeTranslator())->runningSport() . ', 0, 1477839906)'
        );

        $Loop = new JobLoop([
            JobLoop::ELEVATION => true,
            JobLoop::ELEVATION_OVERWRITE => true,
            JobLoop::VO2MAX => true,
            JobLoop::TRIMP => true,
        ], $this->connection, 0, 'runalyze_', Configuration::General(new FakeTranslator())->runningSport(), new FakeTranslator(), self::getContainer()->get(LegacyCache::class), $this->activityView);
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
        $this->connection->executeStatement('INSERT INTO `runalyze_training` (`id`, `distance`, `s`, `elevation`, `routeid`, `accountid`, `sportid`, `time`) VALUES (1, 10, 3600, 42, 1, 0, ' . Configuration::General(new FakeTranslator())->runningSport() . ', 1477839906)');
        $this->connection->executeStatement('INSERT INTO `runalyze_route` (`id`, `elevation`, `elevation_up`, `elevation_down`, `accountid`) VALUES (1, 123, 123, 123, 0)');

        $Loop = new JobLoop([
            JobLoop::ELEVATION => true,
            JobLoop::ELEVATION_OVERWRITE => true,
        ], $this->connection, 0, 'runalyze_', Configuration::General(new FakeTranslator())->runningSport(), new FakeTranslator(), self::getContainer()->get(LegacyCache::class), $this->activityView);
        $Loop->run();

        $this->assertEquals(123, $this->connection->executeQuery(
            'SELECT `elevation` FROM `runalyze_training` WHERE `id`=1 LIMIT 1'
        )->fetchOne());
    }

    public function testDontOverwriteElevation(): void
    {
        $this->connection->executeStatement('INSERT INTO `runalyze_training` (`id`, `distance`, `s`, `elevation`, `routeid`, `accountid`, `sportid`, `time`) VALUES (1, 10, 3600, 42, 1, 0, ' . Configuration::General(new FakeTranslator())->runningSport() . ', 1477839906)');
        $this->connection->executeStatement('INSERT INTO `runalyze_route` (`id`, `elevation`, `elevation_up`, `elevation_down`, `accountid`) VALUES (1, 123, 123, 123, 0)');

        $Loop = new JobLoop([
            JobLoop::ELEVATION => true,
        ], $this->connection, 0, 'runalyze_', Configuration::General(new FakeTranslator())->runningSport(), new FakeTranslator(), self::getContainer()->get(LegacyCache::class), $this->activityView);
        $Loop->run();

        $this->assertEquals(42, $this->connection->executeQuery(
            'SELECT `elevation` FROM `runalyze_training` WHERE `id`=1 LIMIT 1'
        )->fetchOne());
    }

    public function testUsageOfCorrectElevation(): void
    {
        $this->connection->executeStatement(
            'INSERT INTO `runalyze_training` (`id`, `routeid`, `distance`, `s`, `pulse_avg`, `sportid`, `accountid`, `time`) '
            . 'VALUES (1, 2, 10, 3600, 150, ' . Configuration::General(new FakeTranslator())->runningSport() . ', 0, 1477839906)'
        );
        $this->connection->executeStatement(
            'INSERT INTO `runalyze_training` (`id`, `routeid`, `distance`, `s`, `pulse_avg`, `sportid`, `accountid`, `time`) '
            . 'VALUES (2, 1, 10, 3600, 150, ' . Configuration::General(new FakeTranslator())->runningSport() . ', 0, 1477839906)'
        );
        $this->connection->executeStatement('INSERT INTO `runalyze_route` (`id`, `elevations_corrected`, `accountid`) VALUES (1, "0|100", 0)');
        $this->connection->executeStatement('INSERT INTO `runalyze_route` (`id`, `elevations_corrected`, `accountid`) VALUES (2, "200|0", 0)');

        $Loop = new JobLoop([
            JobLoop::ELEVATION => true,
            JobLoop::ELEVATION_OVERWRITE => true,
            JobLoop::VO2MAX => true,
        ], $this->connection, 0, 'runalyze_', Configuration::General(new FakeTranslator())->runningSport(), new FakeTranslator(), self::getContainer()->get(LegacyCache::class), $this->activityView);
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
            . 'VALUES (1, 2, 10, 3600, 150, ' . Configuration::General(new FakeTranslator())->runningSport() . ', 0, 1477839906)'
        );
        $this->connection->executeStatement(
            'INSERT INTO `runalyze_training` (`id`, `routeid`, `distance`, `s`, `pulse_avg`, `sportid`, `accountid`, `time`) '
            . 'VALUES (2, 1, 10, 3600, 150, ' . Configuration::General(new FakeTranslator())->runningSport() . ', 0, 1477839906)'
        );
        $this->connection->executeStatement('INSERT INTO `runalyze_route` (`id`, `elevation`, `elevation_up`, `elevation_down`, `accountid`) VALUES (1, 200, 200, 0, 0)');
        $this->connection->executeStatement('INSERT INTO `runalyze_route` (`id`, `elevation`, `elevation_up`, `elevation_down`, `accountid`) VALUES (2, 200, 0, 200, 0)');

        $Loop = new JobLoop([
            JobLoop::VO2MAX => true,
        ], $this->connection, 0, 'runalyze_', Configuration::General(new FakeTranslator())->runningSport(), new FakeTranslator(), self::getContainer()->get(LegacyCache::class), $this->activityView);
        $Loop->run();

        $vo2maxElevationDown = $this->connection->executeQuery('SELECT `vo2max_with_elevation` FROM `runalyze_training` WHERE `id`=1 LIMIT 1')
            ->fetchOne();
        $vo2maxElevationUp = $this->connection->executeQuery('SELECT `vo2max_with_elevation` FROM `runalyze_training` WHERE `id`=2 LIMIT 1')
            ->fetchOne();

        $this->assertGreaterThan($vo2maxElevationDown, $vo2maxElevationUp);
    }

    public function testLoopIgnoresForeignRouteAndTrackdataAndDoesNotUpdateOtherAccounts(): void
    {
        $runningSport = Configuration::General(new FakeTranslator())->runningSport();
        $this->connection->executeStatement('INSERT INTO runalyze_route (id, accountid, elevation, elevation_up, elevation_down) VALUES (1, 1, 999, 999, 999)');
        $this->connection->executeStatement('INSERT INTO runalyze_training (id, accountid, sportid, time, distance, s, pulse_avg, elevation, routeid, trimp) VALUES (1, 0, ?, 1477839906, 10, 3600, 150, 42, 1, 0), (2, 0, ?, 1477839906, 10, 3600, 150, 42, NULL, 0), (3, 1, ?, 1477839906, 10, 3600, 150, 123, 1, 17)', [$runningSport, $runningSport, $runningSport]);
        $this->connection->executeStatement('INSERT INTO runalyze_trackdata (accountid, activityid, time, heartrate) VALUES (1, 1, ?, ?)', ['0|1800|3600', '190|190|190']);

        $job = new JobLoop([
            JobLoop::ELEVATION => true,
            JobLoop::ELEVATION_OVERWRITE => true,
            JobLoop::TRIMP => true,
        ], $this->connection, 0, 'runalyze_', $runningSport, new FakeTranslator(), self::getContainer()->get(LegacyCache::class), $this->activityView);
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

    public function testIgnoreVO2maxForNotRunning(): void
    {
        $this->connection->executeStatement(
            'INSERT INTO `runalyze_training` (`id`, `distance`, `s`, `pulse_avg`, `sportid`, `accountid`, `time`) '
            . 'VALUES (1, 10, 3600, 150, ' . (Configuration::General(new FakeTranslator())->runningSport() + 1) . ', 0, 1477839906)'
        );

        $Loop = new JobLoop([
            JobLoop::VO2MAX => true,
            JobLoop::TRIMP => true,
        ], $this->connection, 0, 'runalyze_', Configuration::General(new FakeTranslator())->runningSport(), new FakeTranslator(), self::getContainer()->get(LegacyCache::class), $this->activityView);
        $Loop->run();

        $data = $this->connection->executeQuery('SELECT * FROM `runalyze_training` WHERE `id`=1 LIMIT 1')
            ->fetchAssociative();
        $this->assertIsArray($data);
        $this->assertEquals(0, $data['vo2max']);
        $this->assertEquals(0, $data['vo2max_by_time']);
        $this->assertEquals(0, $data['vo2max_with_elevation']);
        $this->assertNotEquals(0, $data['trimp']);
    }
}
