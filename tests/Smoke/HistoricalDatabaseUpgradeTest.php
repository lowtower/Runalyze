<?php

declare(strict_types=1);

namespace App\Tests\Smoke;

use App\Component\Unit\PaceUnit;
use App\Entity\Route;
use App\Entity\Trackdata;
use App\Entity\Training;
use Doctrine\Deprecations\Deprecation;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[Group('requiresKernel')]
#[Group('requiresDoctrine')]
final class HistoricalDatabaseUpgradeTest extends KernelTestCase
{
    use MigratesHistoricalDatabaseTrait;

    private const string FIXTURES = 'tests/fixtures/historical/2016-08-09/';

    private const string VERSION_4_3 = 'tests/fixtures/historical/4.3.0/';

    private const string VERSION_4_3_MODERNISED = 'tests/fixtures/historical/4.3.0-modernised/';

    public function testDatabaseFrom2016CanBeUpgradedToTheCurrentSchema(): void
    {
        $this->import(self::FIXTURES . 'structure.sql');
        $this->import(self::FIXTURES . 'data.sql');
        Deprecation::enableTrackingDeprecations();
        $implicitCommits = $this->countImplicitCommits();
        $this->assertMigrationSucceeds();

        $this->assertSame($implicitCommits, $this->countImplicitCommits(), 'Migrations that change the schema must not be transactional.');
        $this->assertSame(
            count((array) glob(self::getContainer()->getParameter('kernel.project_dir') . '/migrations/Version*.php')),
            $this->rowCount('migration_versions')
        );
        $this->assertSame(0, $this->rowCount('route', '`lock` = 1'));
        $this->assertSame(0, $this->rowCount('trackdata', '`lock` = 1'));

        $this->assertActivityIsCorrected();
        $this->assertBrokenRecordingIsCleaned();
    }

    public function testDatabaseOfVersion43KeepsItsActivities(): void
    {
        $this->importDatabase(self::VERSION_4_3);
        $rowCounts = $this->rowCounts();

        $this->assertMigrationSucceeds();

        $this->assertEquals($rowCounts, array_intersect_key($this->rowCounts(), $rowCounts));
        $this->assertAccountOfVersion43CanStillLogIn();
        $this->assertRunOfVersion43IsComplete();
        $this->assertSwimOfVersion43IsComplete();
        $this->assertSame(2, $this->activity(1)->getRpe(), 'An RPE of 8 on the scale from 6 to 20 is a 2 on the scale from 1 to 10.');
    }

    public function testTextsWithEmojisCanBeSavedAfterTheUpgrade(): void
    {
        $this->importDatabase(self::VERSION_4_3);
        $this->assertMigrationSucceeds();
        $this->activity(1)
            ->setTitle('Neujahrslauf 🏃')
            ->setNotes('Schön 🎉');
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        $entityManager->flush();
        $entityManager->clear();

        $this->assertSame('Neujahrslauf 🏃', $this->activity(1)->getTitle());
        $this->assertSame('Schön 🎉', $this->activity(1)->getNotes());
    }

    public function testDifferentEmojisAreDifferentTexts(): void
    {
        $this->importDatabase(self::VERSION_4_3);
        $this->assertMigrationSucceeds();

        $this->connection->update('`' . $this->prefix . 'tag`', [
            'tag' => '🏃',
        ], [
            'id' => 1,
        ]);

        $this->assertSame(1, $this->rowCount('tag', "`tag` = '🏃'"));
        $this->assertSame(0, $this->rowCount('tag', "`tag` = '🚴'"));
    }

    public function testDatabaseOfTheModernisedVersion43KeepsItsActivities(): void
    {
        $this->importDatabase(self::VERSION_4_3_MODERNISED, self::VERSION_4_3 . 'data.sql');
        $this->import(self::VERSION_4_3_MODERNISED . 'data.sql');
        $rowCounts = $this->rowCounts();
        $rowCounts['equipment_to_sport'] = $rowCounts['equipment_spor'];
        unset($rowCounts['equipment_spor']);

        $this->assertMigrationSucceeds();

        $this->assertEquals($rowCounts, array_intersect_key($this->rowCounts(), $rowCounts));
        $this->assertAccountOfVersion43CanStillLogIn();
        $this->assertRunOfVersion43IsComplete();
        $this->assertSwimOfVersion43IsComplete();
        $this->assertSame(8, $this->activity(1)->getRpe(), 'The RPE already uses the scale from 1 to 10.');
        $this->assertSame(
            [
                'keys' => ['FIT calories'],
                'data' => [[
                    'FIT calories' => 7,
                ], [], [
                    'FIT calories' => 8,
                ]],
            ],
            $this->activity(1)->getSplitsAdditional()
        );
        $this->assertNull($this->activity(2)->getSplitsAdditional());
    }

    private function importDatabase(string $directory, ?string $dataFile = null): void
    {
        $this->import($directory . 'structure.sql');
        $this->import($directory . 'migration-history.sql');
        $this->import($dataFile ?? $directory . 'data.sql');
    }

    /**
     * @return array<string, int> number of rows by table name without prefix
     */
    private function rowCounts(): array
    {
        $rowCounts = [];

        foreach ($this->connection->fetchFirstColumn('SHOW TABLES LIKE "' . $this->prefix . '%"') as $table) {
            $name = substr((string) $table, strlen($this->prefix));
            $rowCounts[$name] = $this->rowCount($name);
        }

        unset($rowCounts['migration_versions']);

        return $rowCounts;
    }

    private function assertAccountOfVersion43CanStillLogIn(): void
    {
        $account = $this->activity(1)
            ->getAccount();

        $this->assertSame('v43_user', $account->getUsername());
        $this->assertTrue(
            self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($account, 'runalyze43')
        );
    }

    private function assertRunOfVersion43IsComplete(): void
    {
        $activity = $this->activity(1);
        $route = $activity->getRoute();
        $trackdata = $activity->getTrackdata();
        $pauses = $trackdata?->getPauses();

        $this->assertSame('Neujahrslauf', $activity->getTitle());
        $this->assertSame('Schöner <b>Lauf</b>', $activity->getNotes());
        $this->assertSame('2018-01-01 07:30:05', $activity->getDateTime()->format('Y-m-d H:i:s'));
        $this->assertSame(60, $activity->getTimezoneOffset());
        $this->assertTrue($activity->isPublic());
        $this->assertSame(PaceUnit::SecondsPerKilometer, $activity->getSport()->getSpeedUnit());
        $this->assertSame('Race', $activity->getType()?->getName());
        $this->assertSame('Köln', ($activity->getTag()->first() ?: null)?->getTag());
        $this->assertSame('Trail shoes', ($activity->getEquipment()->first() ?: null)?->getName());
        $this->assertSame(0.4, $activity->getDistance());
        $this->assertSame(120.5, $activity->getS());
        $this->assertSame(0, $activity->getWindDeg());
        $this->assertSame('0.200|1:00-R0.000|0:10-0.200|0:51', $activity->getSplits()?->toString());
        $this->assertSame(119.0, $activity->getRaceresult()?->getOfficialTime());
        $this->assertSame([542, 544, 538], $activity->getHrv()?->getData());

        $this->assertSame('Grüngürtel', $route?->getName());
        $this->assertCount(4, (array) $route->getGeohashes());
        $this->assertSame([50, null, 55, 60], $route->getElevationsOriginal());

        $this->assertSame([30, 60, 90, 121], $trackdata?->getTime());
        $this->assertSame([0.1, 0.2, 0.3, 0.4], $trackdata->getDistance());
        $this->assertSame([140, 150, 155, 160], $trackdata->getHeartrate());
        $this->assertCount(1, $pauses);
        $this->assertSame(10.0, $pauses[0]->getDuration());
    }

    private function assertSwimOfVersion43IsComplete(): void
    {
        $activity = $this->activity(2);
        $swimdata = $activity->getSwimdata();

        $this->assertSame(PaceUnit::SecondsPer100m, $activity->getSport()->getSpeedUnit());
        $this->assertFalse($activity->isPublic());
        $this->assertSame([20, 22], $swimdata?->getStroke());
        $this->assertSame(5000, $swimdata->getPoolLength());
    }

    private function countImplicitCommits(): int
    {
        return Deprecation::getTriggeredDeprecations()['https://github.com/doctrine/migrations/issues/1169'] ?? 0;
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

    private function rowCount(string $table, string $condition = '1 = 1'): int
    {
        return (int) $this->connection->fetchOne(sprintf('SELECT COUNT(*) FROM `%s%s` WHERE %s', $this->prefix, $table, $condition));
    }
}
