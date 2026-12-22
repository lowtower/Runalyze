<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Smoke;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Command\InstallDatabaseCommand;
use Runalyze\Bundle\CoreBundle\Entity\Route;
use Runalyze\Bundle\CoreBundle\Entity\Trackdata;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

#[Group('requiresKernel')]
#[Group('requiresDoctrine')]
final class HistoricalDatabaseUpgradeTest extends KernelTestCase
{
    private const string FIXTURES = 'tests/fixtures/historical/2016-08-09/';

    private Connection $connection;

    private string $prefix;

    protected function setUp(): void
    {
        self::bootKernel([
            'environment' => 'test_empty',
        ]);

        $this->connection = self::getContainer()->get(Connection::class);
        $this->prefix = self::getContainer()->getParameter('app.database_prefix');

        $this->dropAllTables();
        $this->import('structure.sql');
        $this->import('data.sql');
    }

    protected function tearDown(): void
    {
        $this->dropAllTables();

        parent::tearDown();
    }

    public function testDatabaseFrom2016CanBeUpgradedToTheCurrentSchema(): void
    {
        $this->migrate();

        $this->assertSame(
            count((array) glob(self::getContainer()->getParameter('kernel.project_dir') . '/migrations/Version*.php')),
            $this->rowCount('migration_versions')
        );
        $this->assertSame(0, $this->rowCount('route', '`lock` = 1'));
        $this->assertSame(0, $this->rowCount('trackdata', '`lock` = 1'));

        $this->assertActivityIsCorrected();
        $this->assertBrokenRecordingIsCleaned();
    }

    private function assertActivityIsCorrected(): void
    {
        $this->assertSame(
            'u0v90mey4wr9||rp9092c|xh7kdtg',
            $this->connection->fetchOne('SELECT `geohashes` FROM `' . $this->prefix . 'route` WHERE `id` = 1')
        );

        $activity = $this->activity(1);
        $route = $activity->getRoute();
        $trackdata = $activity->getTrackdata();

        $this->assertInstanceOf(Route::class, $route);
        $this->assertInstanceOf(Trackdata::class, $trackdata);
        $this->assertSame('Morning run', $activity->getTitle());
        $this->assertSame('historical_user', $activity->getAccount()->getUsername());
        $this->assertCount(1, $activity->getEquipment());
        $this->assertGreaterThan(0.0, $activity->getClimbScore());
        $this->assertEqualsWithDelta(1.0, $activity->getPercentageHilly(), PHP_FLOAT_EPSILON);
        $this->assertSame(['u0v90mey4wr9', 'u0v90mey4wr9', 'u0v90rp9092c', 'u0v90xh7kdtg'], $route->getGeohashes());
        $this->assertSame([100, 100, 105, 110], $route->getElevationsCorrected());
        $this->assertSame([10, 20, 30, 40], $trackdata->getTime());
        $this->assertSame([120, 120, 125, 130], $trackdata->getHeartrate());
        $this->assertSame([81, 82, 83, 84], $trackdata->getCadence());
    }

    private function assertBrokenRecordingIsCleaned(): void
    {
        $trackdata = $this->activity(2)
            ->getTrackdata();

        $this->assertInstanceOf(Trackdata::class, $trackdata);
        $this->assertNull($trackdata->getTime());
        $this->assertSame([0.1, 0.1, 0.3, 0.4], $trackdata->getDistance());
        $this->assertNull($trackdata->getHeartrate());
        $this->assertSame([80, 81, 82, 83], $trackdata->getCadence());
    }

    private function activity(int $id): Training
    {
        $activity = self::getContainer()->get(EntityManagerInterface::class)
            ->find(Training::class, $id);

        $this->assertInstanceOf(Training::class, $activity);

        return $activity;
    }

    private function migrate(): void
    {
        $application = new Application(self::$kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();

        $input = new ArrayInput([
            'command' => 'doctrine:migrations:migrate',
        ]);
        $input->setInteractive(false);

        $this->assertSame(0, $application->run($input, $output), $output->fetch());
    }

    private function rowCount(string $table, string $condition = '1 = 1'): int
    {
        return (int) $this->connection->fetchOne(sprintf('SELECT COUNT(*) FROM `%s%s` WHERE %s', $this->prefix, $table, $condition));
    }

    private function import(string $file): void
    {
        $projectDirectory = self::getContainer()->getParameter('kernel.project_dir');
        $statements = new InstallDatabaseCommand($this->connection, $projectDirectory, $this->prefix)
            ->getSqlFileAsArray($projectDirectory . '/' . self::FIXTURES . $file, $this->prefix);

        $this->assertNotEmpty($statements);

        foreach ($statements as $statement) {
            $this->connection->executeStatement($statement);
        }
    }

    private function dropAllTables(): void
    {
        $tables = $this->connection->fetchFirstColumn('SHOW TABLES LIKE "' . $this->prefix . '%"');

        $this->connection->executeStatement('SET foreign_key_checks = 0');

        try {
            foreach ($tables as $table) {
                $this->connection->executeStatement('DROP TABLE ' . $this->connection->quoteSingleIdentifier($table));
            }
        } finally {
            $this->connection->executeStatement('SET foreign_key_checks = 1');
        }
    }
}
