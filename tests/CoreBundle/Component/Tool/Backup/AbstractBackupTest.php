<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Tool\Backup;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Result;
use PDOException;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\AbstractBackup;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\JsonBackup;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\JsonBackupAnalyzer;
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
            protected function saveRowsFromStatement(string $tableName, array $columnInfo, Result $statement): void {}
        };

        $backup->run();

        $this->assertFileExists($this->filename);
        $this->assertSame(['.', '..', 'backup.json.gz'], scandir($this->directory));
    }

    public function testJsonBackupPublishesArchiveAndRemovesTemporaryFile(): void
    {
        $connection = $this->connection();
        $backup = new JsonBackup($this->filename, 1, $connection, 'runalyze_', '3.2.0');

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

    public function testFailedBackupPreservesExistingArchive(): void
    {
        file_put_contents($this->filename, 'existing archive');
        $failure = new PDOException('Backup query failed');
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->once())
            ->method('fetchAllAssociative')
            ->with('SHOW COLUMNS FROM runalyze_account')
            ->willThrowException($failure);

        $backup = new JsonBackup($this->filename, 1, $connection, 'runalyze_', '3.2.0');

        try {
            $backup->run();
            $this->fail('The original database exception must be propagated.');
        } catch (PDOException $pdoException) {
            $this->assertSame($failure, $pdoException);
        }

        $this->assertSame('existing archive', file_get_contents($this->filename));
        $this->assertSame(['.', '..', 'backup.json.gz'], scandir($this->directory));
    }
}
