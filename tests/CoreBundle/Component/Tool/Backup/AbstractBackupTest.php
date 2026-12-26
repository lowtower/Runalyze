<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Tool\Backup;

use App\Tests\Fixture\MariaDbAccountFixture;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\DBAL\Result;
use JsonException;
use PDO;
use Pdo\Mysql;
use PDOException;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\AbstractBackup;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\JsonBackup;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\JsonBackupAnalyzer;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\SqlBackup;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;

#[\PHPUnit\Framework\Attributes\Group('dependsOn')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class AbstractBackupTest extends KernelTestCase
{
    private string $directory;

    private string $filename;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/runalyze-backup-test-' . bin2hex(random_bytes(8));
        new Filesystem()->mkdir($this->directory, 0700);
        $this->filename = $this->directory . '/backup.json.gz';
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
        parent::tearDown();
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $this->assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    public function testThatBackupQueriesDoWork(): void
    {
        $backup = new class($this->filename, 1, $this->connection(), 'runalyze_', '3.2.0') extends AbstractBackup {
            protected function saveTableRows(string $tableName): void
            {
                iterator_count($this->rows($tableName));
            }
        };

        $backup->run();

        $this->assertFileExists($this->filename);
        $this->assertSame(['.', '..', 'backup.json.gz'], scandir($this->directory));
    }

    public function testBackupsDoNotContainSecondFactorsAndApiTokens(): void
    {
        $this->assertContains('account', AbstractBackup::TABLES);
        $this->assertNotContains('account_two_factor', AbstractBackup::TABLES);
        $this->assertNotContains('account_api_token', AbstractBackup::TABLES);
    }

    public function testJsonBackupPublishesArchiveAndRemovesTemporaryFile(): void
    {
        $connection = $this->connection();
        $queries = $this->createMock(Connection::class);
        $queries->expects($this->never())->method('fetchAllAssociative');
        $queries->expects($this->exactly(20))
            ->method('executeQuery')
            ->willReturnCallback(function (string $query, array $params) use ($connection): Result {
                $this->assertStringStartsWith('SELECT * FROM `runalyze_', $query);
                $this->assertStringNotContainsString('`runalyze_account`', $query);
                $this->assertSame([1], $params);

                return $connection->executeQuery($query, $params);
            });
        $backup = new JsonBackup($this->filename, 1, $queries, 'runalyze_', '3.2.0');

        $this->assertFileDoesNotExist($this->filename);

        $backup->run();

        $compressed = file_get_contents($this->filename);
        $this->assertIsString($compressed);
        $contents = gzdecode($compressed);
        $this->assertIsString($contents);
        $this->assertStringStartsWith("version=3.2.0\n\n{\"TABLE\":\"runalyze_account\"}\n\n", $contents);
        $this->assertStringContainsString('{"TABLE":"runalyze_sport"}', $contents);
        $this->assertSame(['.', '..', 'backup.json.gz'], scandir($this->directory));

        $analyzer = new JsonBackupAnalyzer($this->filename, '3.2.0');
        $this->assertTrue($analyzer->fileIsOkay());
        $this->assertSame([], $analyzer->errors());
        $this->assertSame(0, $analyzer->count('runalyze_account'));
        $this->assertSame((int) $connection->fetchOne('SELECT COUNT(*) FROM runalyze_sport WHERE accountid = ?', [1]), $analyzer->count('runalyze_sport'));
        $this->assertSame((int) $connection->fetchOne('SELECT COUNT(*) FROM runalyze_plugin_conf WHERE pluginid IN (SELECT id FROM runalyze_plugin WHERE accountid = ?)', [1]), $analyzer->count('runalyze_plugin_conf'));
    }

    public function testRelationRowsAreExportedOnlyForTheirAccountInBothFormats(): void
    {
        $connection = $this->connection();
        $connection->beginTransaction();

        try {
            $unrelatedAccountId = 765439;
            $connection->insert('runalyze_account', [
                'id' => $unrelatedAccountId,
                'username' => 'backup-unrelated-account',
                'mail' => 'backup-unrelated-account@example.test',
            ]);

            MariaDbAccountFixture::replaceLegacyAccounts($connection);

            $this->assertSame('backup-unrelated-account', $connection->fetchOne('SELECT username FROM runalyze_account WHERE id = ?', [$unrelatedAccountId]));
            $firstRows = $this->createRelationRows($connection, 0);
            $secondRows = $this->createRelationRows($connection, 1);

            foreach ([0, 1] as $accountId) {
                $ownRows = $accountId === 0 ? $firstRows : $secondRows;
                $foreignRows = $accountId === 0 ? $secondRows : $firstRows;
                $jsonFilename = $this->directory . '/account-' . $accountId . '.json.gz';
                $sqlFilename = $this->directory . '/account-' . $accountId . '.sql.gz';
                new JsonBackup($jsonFilename, $accountId, $connection, 'runalyze_', '3.2.0')->run();
                new SqlBackup($sqlFilename, $accountId, $connection, 'runalyze_', '3.2.0')->run();

                $json = $this->readArchive($jsonFilename);
                $sql = $this->readArchive($sqlFilename);
                foreach ($ownRows as $table => $row) {
                    $this->assertStringContainsString($this->jsonRow($row) . "\n", $json, $table);
                    $this->assertStringNotContainsString($this->jsonRow($foreignRows[$table]) . "\n", $json, $table);
                    $this->assertStringContainsString($this->sqlRow($table, $row) . "\n", $sql, $table);
                    $this->assertStringNotContainsString($this->sqlRow($table, $foreignRows[$table]) . "\n", $sql, $table);
                }
            }

            $emptyAccountId = 2147483647;
            $this->assertFalse($connection->fetchOne('SELECT id FROM runalyze_account WHERE id = ?', [$emptyAccountId]));
            $jsonFilename = $this->directory . '/empty.json.gz';
            $sqlFilename = $this->directory . '/empty.sql.gz';
            new JsonBackup($jsonFilename, $emptyAccountId, $connection, 'runalyze_', '3.2.0')->run();
            new SqlBackup($sqlFilename, $emptyAccountId, $connection, 'runalyze_', '3.2.0')->run();
            $json = $this->readArchive($jsonFilename);
            $sql = $this->readArchive($sqlFilename);

            foreach (array_keys($firstRows) as $table) {
                $this->assertStringContainsString('{"TABLE":"' . $table . '"}' . "\n\n", $json);
                $this->assertStringNotContainsString('INSERT INTO ' . $table . ' VALUES(', $sql);
            }
        } finally {
            $connection->rollBack();
        }
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function createRelationRows(Connection $connection, int $accountId): array
    {
        $connection->insert('runalyze_sport', [
            'name' => 'Backup sport',
            'accountid' => $accountId,
        ]);
        $sportId = (int) $connection->lastInsertId();

        $connection->insert('runalyze_equipment_type', [
            'name' => 'Backup equipment type',
            'accountid' => $accountId,
        ]);
        $equipmentTypeId = (int) $connection->lastInsertId();

        $connection->insert('runalyze_equipment', [
            'name' => 'Backup equipment',
            'typeid' => $equipmentTypeId,
            'notes' => '',
            'accountid' => $accountId,
        ]);
        $equipmentId = (int) $connection->lastInsertId();

        $connection->insert('runalyze_training', [
            'sportid' => $sportId,
            'time' => 1477839906,
            's' => 2,
            'accountid' => $accountId,
        ]);
        $activityId = (int) $connection->lastInsertId();

        $connection->insert('runalyze_tag', [
            'tag' => 'Backup tag',
            'accountid' => $accountId,
        ]);
        $tagId = (int) $connection->lastInsertId();

        $connection->insert('runalyze_plugin', [
            '`key`' => 'BackupPlugin',
            'accountid' => $accountId,
        ]);
        $pluginId = (int) $connection->lastInsertId();

        $relations = [
            'runalyze_plugin_conf' => [
                'pluginid' => $pluginId,
                'config' => 'backup',
                'value' => 'backup-' . $accountId,
            ],
            'runalyze_equipment_sport' => [
                'sportid' => $sportId,
                'equipment_typeid' => $equipmentTypeId,
            ],
            'runalyze_equipment_to_sport' => [
                'sportid' => $sportId,
                'equipment_id' => $equipmentId,
            ],
            'runalyze_activity_equipment' => [
                'activityid' => $activityId,
                'equipmentid' => $equipmentId,
            ],
            'runalyze_activity_tag' => [
                'activityid' => $activityId,
                'tagid' => $tagId,
            ],
        ];

        $rows = [];
        foreach ($relations as $table => $values) {
            $connection->insert($table, $values);
            $where = array_map(static fn (string $column): string => $column . ' = ?', array_keys($values));
            $row = $connection->fetchAssociative('SELECT * FROM ' . $table . ' WHERE ' . implode(' AND ', $where), array_values($values));
            $this->assertIsArray($row);
            $rows[$table] = $row;
        }

        return $rows;
    }

    private function readArchive(string $filename): string
    {
        $compressed = file_get_contents($filename);
        $this->assertIsString($compressed);
        $contents = gzdecode($compressed);
        $this->assertIsString($contents);

        return $contents;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function jsonRow(array $row): string
    {
        $id = $row['id'] ?? '';
        unset($row['id']);

        return '{"' . $id . '":' . json_encode($row, JSON_THROW_ON_ERROR) . '}';
    }

    /**
     * @param array<string, mixed> $row
     */
    private function sqlRow(string $table, array $row): string
    {
        return 'INSERT INTO ' . $table . ' VALUES("' . implode('","', $row) . '");';
    }

    public function testInvalidUtf8CannotReplaceTheLastValidArchive(): void
    {
        file_put_contents($this->filename, 'existing archive');
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->once())
            ->method('executeQuery')
            ->willReturn($this->connection()->executeQuery("SELECT 1 AS id, 42 AS accountid, UNHEX('FF') AS value"));

        try {
            $this->expectException(JsonException::class);
            new JsonBackup($this->filename, 42, $connection, 'runalyze_', '3.2.0')->run();
        } finally {
            $this->assertSame('existing archive', file_get_contents($this->filename));
            $this->assertSame(['.', '..', 'backup.json.gz'], scandir($this->directory));
        }
    }

    public function testFailedBackupPreservesExistingArchive(): void
    {
        file_put_contents($this->filename, 'existing archive');
        $failure = new PDOException('Backup query failed');
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->once())
            ->method('executeQuery')
            ->with('SELECT * FROM `runalyze_account` WHERE `id`=? LIMIT 1', [1])
            ->willThrowException($failure);

        $backup = new SqlBackup($this->filename, 1, $connection, 'runalyze_', '3.2.0');

        try {
            $backup->run();
            $this->fail('The original database exception must be propagated.');
        } catch (PDOException $pdoException) {
            $this->assertSame($failure, $pdoException);
        }

        $this->assertSame('existing archive', file_get_contents($this->filename));
        $this->assertSame(['.', '..', 'backup.json.gz'], scandir($this->directory));
    }

    public function testRowsAreStreamedWithoutChangingTheConnectionPermanently(): void
    {
        $connection = $this->connection();
        $nativeConnection = $connection->getNativeConnection();
        $this->assertInstanceOf(PDO::class, $nativeConnection);

        $backup = new class($this->filename, 1, $connection, 'runalyze_', '3.2.0') extends AbstractBackup {
            /**
             * @var list<mixed>
             */
            public array $bufferedWhileReading = [];

            protected function saveTableRows(string $tableName): void
            {
                $nativeConnection = $this->connection->getNativeConnection();

                foreach ($this->rows($tableName) as $row) {
                    $this->bufferedWhileReading[] = $nativeConnection instanceof PDO ? (bool) $nativeConnection->getAttribute(Mysql::ATTR_USE_BUFFERED_QUERY) : null;
                }
            }
        };

        $connection->beginTransaction();

        try {
            MariaDbAccountFixture::replaceLegacyAccounts($connection);
            $this->createRelationRows($connection, 1);
            $backup->run();
        } finally {
            $connection->rollBack();
        }

        $this->assertSame([false], array_values(array_unique($backup->bufferedWhileReading)));
        $this->assertTrue((bool) $nativeConnection->getAttribute(Mysql::ATTR_USE_BUFFERED_QUERY));
    }

    public function testConnectionBuffersResultsAgainAfterFailedBackupQuery(): void
    {
        $connection = $this->connection();
        $nativeConnection = $connection->getNativeConnection();
        $this->assertInstanceOf(PDO::class, $nativeConnection);

        try {
            new JsonBackup($this->filename, 1, $connection, 'missing_', '3.2.0')->run();
            $this->fail('The database exception must be propagated.');
        } catch (TableNotFoundException) {
            $this->assertTrue((bool) $nativeConnection->getAttribute(Mysql::ATTR_USE_BUFFERED_QUERY));
        }
    }

    public function testSqlBackupDistinguishesZeroAndEmptyValuesFromMissingValues(): void
    {
        $connection = $this->connection();
        $connection->beginTransaction();

        try {
            MariaDbAccountFixture::replaceLegacyAccounts($connection);
            $connection->insert('runalyze_sport', [
                'name' => 'Backup sport',
                'accountid' => 1,
            ]);
            $connection->insert('runalyze_training', [
                'sportid' => (int) $connection->lastInsertId(),
                'time' => 1477839906,
                's' => 2,
                'temperature' => 0,
                'wind_speed' => null,
                'notes' => '',
                'title' => "Line \"one\"\nLine two",
                'accountid' => 1,
            ]);
            $id = (int) $connection->lastInsertId();
            $select = 'SELECT temperature, wind_speed, notes, title FROM runalyze_training WHERE id = ?';
            $expected = $connection->fetchAssociative($select, [$id]);

            new SqlBackup($this->filename, 1, $connection, 'runalyze_', '3.2.0')->run();
            preg_match_all('/^INSERT INTO runalyze_training VALUES.*;$/m', $this->readArchive($this->filename), $statements);
            $this->assertCount(1, $statements[0]);

            $connection->delete('runalyze_training', [
                'id' => $id,
            ]);
            $connection->executeStatement($statements[0][0]);

            $this->assertSame($expected, $connection->fetchAssociative($select, [$id]));
            $this->assertNotNull($expected['temperature'] ?? null);
        } finally {
            $connection->rollBack();
        }
    }
}
