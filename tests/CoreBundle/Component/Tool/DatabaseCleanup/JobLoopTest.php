<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Tool\DatabaseCleanup;

use PDOforRunalyze;
use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Component\Tool\DatabaseCleanup\JobLoop;
use Runalyze\Configuration;
use Runalyze\Tests\DatabaseTestCase;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

#[\PHPUnit\Framework\Attributes\Group('dependsOn')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
final class JobLoopTest extends DatabaseTestCase
{
    protected PDOforRunalyze $PDO;

    protected function setUp(): void
    {
        parent::setUp();

        $this->PDO = \DB::getInstance();
        $this->PDO->stopAddingAccountID();
        $this->PDO->exec('TRUNCATE TABLE `runalyze_route`');
        $this->PDO->exec('TRUNCATE TABLE `runalyze_trackdata`');
        $this->PDO->exec('DELETE FROM `runalyze_training`');
        $this->PDO->startAddingAccountID();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        $this->PDO->stopAddingAccountID();
        $this->PDO->exec('TRUNCATE TABLE `runalyze_route`');
        $this->PDO->exec('TRUNCATE TABLE `runalyze_trackdata`');
        $this->PDO->exec('DELETE FROM `runalyze_training`');
        $this->PDO->startAddingAccountID();
    }

    public function testRouteLoopUsesExplicitTranslatorWithoutRegistry(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')
            ->willReturnCallback(static fn (string $id): string => 'translated-' . $id);
        $property = new ReflectionProperty(TranslatorRegistry::class, 'translator');
        $originalTranslator = $property->getValue();
        $property->setValue(null, null);

        try {
            $job = new JobLoop([
                JobLoop::ELEVATION => true,
            ], $this->PDO, 0, 'runalyze_', 1, $translator);
            $job->run();

            $this->assertSame(['translated-Elevations have been recalculated for 0 routes.'], $job->messages());
            $this->assertFalse(TranslatorRegistry::has());
        } finally {
            $property->setValue(null, $originalTranslator);
        }
    }

    public function testNoLoopForSingleActivity(): void
    {
        $this->PDO->exec(
            'INSERT INTO `runalyze_training` (`id`, `distance`, `s`, `pulse_avg`, `sportid`, `accountid`, `time`) '
            . 'VALUES (1, 10, 3600, 150, ' . Configuration::General(new \Runalyze\Tests\Fake\FakeTranslator())->runningSport() . ', 0, 1477839475)'
        );

        $Loop = new JobLoop([], $this->PDO, 0, 'runalyze_', Configuration::General(new \Runalyze\Tests\Fake\FakeTranslator())->runningSport(), new \Runalyze\Tests\Fake\FakeTranslator());
        $Loop->run();

        $data = $this->PDO->query('SELECT * FROM `runalyze_training` WHERE `id`=1 LIMIT 1')
            ->fetch();
        $this->assertEquals(0, $data['elevation']);
        $this->assertEquals(0, $data['vo2max']);
        $this->assertEquals(0, $data['vo2max_by_time']);
        $this->assertEquals(0, $data['vo2max_with_elevation']);
        $this->assertEquals(0, $data['trimp']);
    }

    public function testCompleteLoopForSingleActivity(): void
    {
        $this->PDO->exec(
            'INSERT INTO `runalyze_training` (`id`, `distance`, `s`, `pulse_avg`, `sportid`, `accountid`, `time`) '
            . 'VALUES (1, 10, 3600, 150, ' . Configuration::General(new \Runalyze\Tests\Fake\FakeTranslator())->runningSport() . ', 0, 1477839906)'
        );

        $Loop = new JobLoop([
            JobLoop::ELEVATION => true,
            JobLoop::ELEVATION_OVERWRITE => true,
            JobLoop::VO2MAX => true,
            JobLoop::TRIMP => true,
        ], $this->PDO, 0, 'runalyze_', Configuration::General(new \Runalyze\Tests\Fake\FakeTranslator())->runningSport(), new \Runalyze\Tests\Fake\FakeTranslator());
        $Loop->run();

        $data = $this->PDO->query('SELECT * FROM `runalyze_training` WHERE `id`=1 LIMIT 1')
            ->fetch();
        $this->assertNotEquals(0, $data['vo2max']);
        $this->assertNotEquals(0, $data['vo2max_by_time']);
        $this->assertNotEquals(0, $data['vo2max_with_elevation']);
        $this->assertNotEquals(0, $data['trimp']);
    }

    public function testOverwriteElevation(): void
    {
        $this->PDO->exec('INSERT INTO `runalyze_training` (`id`, `distance`, `s`, `elevation`, `routeid`, `accountid`, `sportid`, `time`) VALUES (1, 10, 3600, 42, 1, 0, ' . Configuration::General(new \Runalyze\Tests\Fake\FakeTranslator())->runningSport() . ', 1477839906)');
        $this->PDO->exec('INSERT INTO `runalyze_route` (`id`, `elevation`, `elevation_up`, `elevation_down`, `accountid`) VALUES (1, 123, 123, 123, 0)');

        $Loop = new JobLoop([
            JobLoop::ELEVATION => true,
            JobLoop::ELEVATION_OVERWRITE => true,
        ], $this->PDO, 0, 'runalyze_', Configuration::General(new \Runalyze\Tests\Fake\FakeTranslator())->runningSport(), new \Runalyze\Tests\Fake\FakeTranslator());
        $Loop->run();

        $this->assertEquals(123, $this->PDO->query(
            'SELECT `elevation` FROM `runalyze_training` WHERE `id`=1 LIMIT 1'
        )->fetchColumn());
    }

    public function testDontOverwriteElevation(): void
    {
        $this->PDO->exec('INSERT INTO `runalyze_training` (`id`, `distance`, `s`, `elevation`, `routeid`, `accountid`, `sportid`, `time`) VALUES (1, 10, 3600, 42, 1, 0, ' . Configuration::General(new \Runalyze\Tests\Fake\FakeTranslator())->runningSport() . ', 1477839906)');
        $this->PDO->exec('INSERT INTO `runalyze_route` (`id`, `elevation`, `elevation_up`, `elevation_down`, `accountid`) VALUES (1, 123, 123, 123, 0)');

        $Loop = new JobLoop([
            JobLoop::ELEVATION => true,
        ], $this->PDO, 0, 'runalyze_', Configuration::General(new \Runalyze\Tests\Fake\FakeTranslator())->runningSport(), new \Runalyze\Tests\Fake\FakeTranslator());
        $Loop->run();

        $this->assertEquals(42, $this->PDO->query(
            'SELECT `elevation` FROM `runalyze_training` WHERE `id`=1 LIMIT 1'
        )->fetchColumn());
    }

    public function testUsageOfCorrectElevation(): void
    {
        $this->PDO->exec(
            'INSERT INTO `runalyze_training` (`id`, `routeid`, `distance`, `s`, `pulse_avg`, `sportid`, `accountid`, `time`) '
            . 'VALUES (1, 2, 10, 3600, 150, ' . Configuration::General(new \Runalyze\Tests\Fake\FakeTranslator())->runningSport() . ', 0, 1477839906)'
        );
        $this->PDO->exec(
            'INSERT INTO `runalyze_training` (`id`, `routeid`, `distance`, `s`, `pulse_avg`, `sportid`, `accountid`, `time`) '
            . 'VALUES (2, 1, 10, 3600, 150, ' . Configuration::General(new \Runalyze\Tests\Fake\FakeTranslator())->runningSport() . ', 0, 1477839906)'
        );
        $this->PDO->exec('INSERT INTO `runalyze_route` (`id`, `elevations_corrected`, `accountid`) VALUES (1, "0|100", 0)');
        $this->PDO->exec('INSERT INTO `runalyze_route` (`id`, `elevations_corrected`, `accountid`) VALUES (2, "200|0", 0)');

        $Loop = new JobLoop([
            JobLoop::ELEVATION => true,
            JobLoop::ELEVATION_OVERWRITE => true,
            JobLoop::VO2MAX => true,
        ], $this->PDO, 0, 'runalyze_', Configuration::General(new \Runalyze\Tests\Fake\FakeTranslator())->runningSport(), new \Runalyze\Tests\Fake\FakeTranslator());
        $Loop->run();

        $DataDown = $this->PDO->query('SELECT `elevation`, `vo2max`, `vo2max_with_elevation` FROM `runalyze_training` WHERE `id`=1 LIMIT 1')
            ->fetch();
        $DataUp = $this->PDO->query('SELECT `elevation`, `vo2max`, `vo2max_with_elevation` FROM `runalyze_training` WHERE `id`=2 LIMIT 1')
            ->fetch();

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
        $this->PDO->exec(
            'INSERT INTO `runalyze_training` (`id`, `routeid`, `distance`, `s`, `pulse_avg`, `sportid`, `accountid`, `time`) '
            . 'VALUES (1, 2, 10, 3600, 150, ' . Configuration::General(new \Runalyze\Tests\Fake\FakeTranslator())->runningSport() . ', 0, 1477839906)'
        );
        $this->PDO->exec(
            'INSERT INTO `runalyze_training` (`id`, `routeid`, `distance`, `s`, `pulse_avg`, `sportid`, `accountid`, `time`) '
            . 'VALUES (2, 1, 10, 3600, 150, ' . Configuration::General(new \Runalyze\Tests\Fake\FakeTranslator())->runningSport() . ', 0, 1477839906)'
        );
        $this->PDO->exec('INSERT INTO `runalyze_route` (`id`, `elevation`, `elevation_up`, `elevation_down`, `accountid`) VALUES (1, 200, 200, 0, 0)');
        $this->PDO->exec('INSERT INTO `runalyze_route` (`id`, `elevation`, `elevation_up`, `elevation_down`, `accountid`) VALUES (2, 200, 0, 200, 0)');

        $Loop = new JobLoop([
            JobLoop::VO2MAX => true,
        ], $this->PDO, 0, 'runalyze_', Configuration::General(new \Runalyze\Tests\Fake\FakeTranslator())->runningSport(), new \Runalyze\Tests\Fake\FakeTranslator());
        $Loop->run();

        $vo2maxElevationDown = $this->PDO->query('SELECT `vo2max_with_elevation` FROM `runalyze_training` WHERE `id`=1 LIMIT 1')
            ->fetchColumn();
        $vo2maxElevationUp = $this->PDO->query('SELECT `vo2max_with_elevation` FROM `runalyze_training` WHERE `id`=2 LIMIT 1')
            ->fetchColumn();

        $this->assertGreaterThan($vo2maxElevationDown, $vo2maxElevationUp);
    }

    public function testIgnoreVO2maxForNotRunning(): void
    {
        $this->PDO->exec(
            'INSERT INTO `runalyze_training` (`id`, `distance`, `s`, `pulse_avg`, `sportid`, `accountid`, `time`) '
            . 'VALUES (1, 10, 3600, 150, ' . (Configuration::General(new \Runalyze\Tests\Fake\FakeTranslator())->runningSport() + 1) . ', 0, 1477839906)'
        );

        $Loop = new JobLoop([
            JobLoop::VO2MAX => true,
            JobLoop::TRIMP => true,
        ], $this->PDO, 0, 'runalyze_', Configuration::General(new \Runalyze\Tests\Fake\FakeTranslator())->runningSport(), new \Runalyze\Tests\Fake\FakeTranslator());
        $Loop->run();

        $data = $this->PDO->query('SELECT * FROM `runalyze_training` WHERE `id`=1 LIMIT 1')
            ->fetch();
        $this->assertEquals(0, $data['vo2max']);
        $this->assertEquals(0, $data['vo2max_by_time']);
        $this->assertEquals(0, $data['vo2max_with_elevation']);
        $this->assertNotEquals(0, $data['trimp']);
    }
}
