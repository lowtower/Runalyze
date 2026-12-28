<?php

declare(strict_types=1);

namespace App\Tests\Services\Activity;

use App\Component\Activity\Export\File\Types;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Entity\Account;
use App\Services\Activity\ActivityArchive;
use App\Services\Activity\ActivityPresentationContextFactory;
use App\Services\Configuration\ConfigurationManager;
use App\Tests\Fake\FakeTranslator;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Serializer\Encoder\CsvEncoder;
use ZipArchive;

#[Group('requiresSqlite')]
#[RequiresPhpExtension('zip')]
final class ActivityArchiveTest extends TestCase
{
    private const int ACCOUNT_ID = 10;

    private const int RUN_WITH_ROUTE = 1;

    private const int TREADMILL_RUN = 2;

    private const int ENTERED_BY_HAND = 3;

    private const int OF_ANOTHER_ACCOUNT = 4;

    private const string FILE_OF_RUN = '10-Activity_2026-05-01_08-00_1';

    private const string FILE_OF_TREADMILL_RUN = '10-Activity_2026-05-02_08-00_2';

    private Connection $connection;

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/runalyze-archive-test-' . bin2hex(random_bytes(8));
        new Filesystem()->mkdir($this->directory);

        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);

        foreach ([
            'training (id INTEGER, accountid INTEGER, sportid INTEGER, typeid INTEGER, routeid INTEGER, time INTEGER, s INTEGER, distance REAL, title TEXT, notes TEXT)',
            'trackdata (activityid INTEGER, accountid INTEGER, time TEXT, distance TEXT)',
            'swimdata (activityid INTEGER, accountid INTEGER)',
            'hrv (activityid INTEGER, accountid INTEGER, data TEXT)',
            'route (id INTEGER, accountid INTEGER, name TEXT, geohashes TEXT)',
            'raceresult (activity_id INTEGER, accountid INTEGER)',
            'sport (id INTEGER, accountid INTEGER, name TEXT)',
            'type (id INTEGER, accountid INTEGER, name TEXT)',
            'tag (id INTEGER, accountid INTEGER, tag TEXT)',
            'activity_tag (activityid INTEGER, tagid INTEGER)',
            'equipment (id INTEGER, accountid INTEGER, typeid INTEGER, name TEXT)',
            'equipment_type (id INTEGER, accountid INTEGER)',
            'activity_equipment (activityid INTEGER, equipmentid INTEGER)',
        ] as $table) {
            $this->connection->executeStatement('CREATE TABLE test_' . $table);
        }

        $this->connection->insert('test_sport', [
            'id' => 1,
            'accountid' => self::ACCOUNT_ID,
            'name' => 'Laufen',
        ]);
        $this->insertActivity(self::ENTERED_BY_HAND, '2026-05-03 08:00:00');
        $this->insertActivity(self::RUN_WITH_ROUTE, '2026-05-01 08:00:00', [
            'routeid' => 5,
        ]);
        $this->insertActivity(self::TREADMILL_RUN, '2026-05-02 08:00:00');
        $this->insertActivity(self::OF_ANOTHER_ACCOUNT, '2026-05-01 08:00:00', [
            'accountid' => 20,
        ]);
        $this->insertTrack(self::RUN_WITH_ROUTE);
        $this->insertTrack(self::TREADMILL_RUN);
        $this->connection->insert('test_route', [
            'id' => 5,
            'accountid' => self::ACCOUNT_ID,
            'name' => 'Around the lake',
            'geohashes' => 'u0v90mey4wr9|u0v90rp9092c|u0v90xh7kdtg',
        ]);
    }

    protected function tearDown(): void
    {
        $this->connection->close();
        new Filesystem()->remove($this->directory);
    }

    public function testTcxArchiveContainsEveryRecordedActivityOfTheAccount(): void
    {
        $files = $this->export(Types::TCX);

        $this->assertSame(
            [self::FILE_OF_RUN . '.tcx', self::FILE_OF_TREADMILL_RUN . '.tcx', ActivityArchive::TABLE_FILENAME],
            array_keys($files)
        );
        $this->assertStringContainsString('<TrainingCenterDatabase', $files[self::FILE_OF_RUN . '.tcx']);
        $this->assertStringContainsString('<Trackpoint>', $files[self::FILE_OF_TREADMILL_RUN . '.tcx']);
    }

    public function testGpxArchiveOnlyContainsActivitiesWithARoute(): void
    {
        $files = $this->export(Types::GPX);

        $this->assertSame([self::FILE_OF_RUN . '.gpx', ActivityArchive::TABLE_FILENAME], array_keys($files));
        $this->assertStringContainsString('<trkpt', $files[self::FILE_OF_RUN . '.gpx']);
    }

    public function testTableListsAllActivitiesOfTheAccountInChronologicalOrder(): void
    {
        $table = $this->table(Types::GPX);

        $this->assertSame(['1', '2', '3'], array_column($table, 'id'));
        $this->assertSame(['2026-05-01 08:00:00', '2026-05-02 08:00:00', '2026-05-03 08:00:00'], array_column($table, 'local_start_time'));
        $this->assertSame([self::FILE_OF_RUN . '.gpx', '', ''], array_column($table, 'file'));
    }

    public function testTableContainsTheDetailsOfAnActivity(): void
    {
        $this->connection->update('test_training', [
            'typeid' => 7,
            'title' => 'Köln, Rhein',
            'notes' => "Rain\n\"cold\"",
        ], [
            'id' => self::RUN_WITH_ROUTE,
        ]);
        $this->insertOwn('type', 7, [
            'name' => 'Long run',
        ]);
        $this->insertOwn('equipment_type', 1);

        foreach ([
            1 => 'Shoes',
            2 => 'Watch',
        ] as $id => $name) {
            $this->insertOwn('equipment', $id, [
                'typeid' => 1,
                'name' => $name,
            ]);
            $this->connection->insert('test_activity_equipment', [
                'activityid' => self::RUN_WITH_ROUTE,
                'equipmentid' => $id,
            ]);
        }

        $this->insertOwn('tag', 1, [
            'tag' => 'river',
        ]);
        $this->connection->insert('test_activity_tag', [
            'activityid' => self::RUN_WITH_ROUTE,
            'tagid' => 1,
        ]);

        $this->assertSame([
            'id' => '1',
            'local_start_time' => '2026-05-01 08:00:00',
            'sport' => 'Laufen',
            'type' => 'Long run',
            'title' => 'Köln, Rhein',
            'distance_km' => '2.5',
            'duration_s' => '1200',
            'route' => 'Around the lake',
            'equipment' => 'Shoes, Watch',
            'tags' => 'river',
            'notes' => "Rain\n\"cold\"",
            'file' => self::FILE_OF_RUN . '.tcx',
        ], array_filter($this->table(Types::TCX)[0], static fn (string $value): bool => $value !== ''));
    }

    public function testSpreadsheetsDoNotRunTextsAsFormulas(): void
    {
        $this->connection->update('test_training', [
            'title' => '=HYPERLINK("https://example.com")',
        ], [
            'id' => self::RUN_WITH_ROUTE,
        ]);

        $this->assertStringContainsString("\"'=HYPERLINK(", $this->export(Types::TCX)[ActivityArchive::TABLE_FILENAME]);
    }

    public function testAccountWithoutActivitiesGetsAnArchiveWithAnEmptyTable(): void
    {
        $this->connection->executeStatement('DELETE FROM test_training');

        $this->assertSame([ActivityArchive::TABLE_FILENAME], array_keys($this->export(Types::TCX)));
    }

    public function testFailedExportLeavesNoFile(): void
    {
        try {
            $this->export(-1);
            $this->fail('The file type should be rejected.');
        } catch (InvalidArgumentException) {
            $this->assertSame(['.', '..'], scandir($this->directory));
        }
    }

    /**
     * @return list<array<string, string>>
     */
    private function table(int $fileType): array
    {
        /** @var list<array<string, string>> $table */
        $table = new CsvEncoder()
            ->decode($this->export($fileType)[ActivityArchive::TABLE_FILENAME], CsvEncoder::FORMAT);

        return $table;
    }

    /**
     * @return array<string, string> contents by filename
     */
    private function export(int $fileType): array
    {
        $account = new Account(1_700_000_000);
        new ReflectionProperty(Account::class, 'id')->setValue($account, self::ACCOUNT_ID);
        $translator = new FakeTranslator();
        $configurationManager = $this->createStub(ConfigurationManager::class);
        $configurationManager->method('getList')->willReturn(new RunalyzeConfigurationList($translator));
        $filename = $this->directory . '/archive.zip';

        new ActivityArchive(
            $this->connection,
            new ActivityPresentationContextFactory($this->connection, $configurationManager, $translator, 'test_'),
            $translator,
            'test_',
            new Filesystem()
        )->create($filename, $account, $fileType);

        $this->assertSame(['.', '..', 'archive.zip'], scandir($this->directory));

        $archive = new ZipArchive();
        $this->assertTrue($archive->open($filename, ZipArchive::CHECKCONS));
        $files = [];

        for ($index = 0; $index < $archive->numFiles; ++$index) {
            $files[(string) $archive->getNameIndex($index)] = (string) $archive->getFromIndex($index);
        }

        return $files;
    }

    /**
     * @param array<string, int|string> $values
     */
    private function insertActivity(int $id, string $localStart, array $values = []): void
    {
        $this->insertOwn('training', $id, $values + [
            'sportid' => 1,
            'time' => (int) strtotime($localStart . ' UTC'),
            's' => 1200,
            'distance' => 2.5,
        ]);
    }

    private function insertTrack(int $activityId): void
    {
        $this->connection->insert('test_trackdata', [
            'activityid' => $activityId,
            'accountid' => self::ACCOUNT_ID,
            'time' => '0|600|1200',
            'distance' => '0|1.2|2.5',
        ]);
    }

    /**
     * @param array<string, float|int|string> $values
     */
    private function insertOwn(string $table, int $id, array $values = []): void
    {
        $this->connection->insert('test_' . $table, $values + [
            'id' => $id,
            'accountid' => self::ACCOUNT_ID,
        ]);
    }
}
