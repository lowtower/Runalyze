<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Tool\Backup;

use PDOException;
use PDOforRunalyze;
use PDOStatement;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\AbstractBackup;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\JsonBackup;
use Symfony\Component\Filesystem\Filesystem;

#[\PHPUnit\Framework\Attributes\Group('dependsOn')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
final class AbstractBackupTest extends \PHPUnit\Framework\TestCase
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
    }

    public function testThatBackupQueriesDoWork(): void
    {
        $backup = new class($this->filename, 1, \DB::getInstance(), 'runalyze_', '3.2.0') extends AbstractBackup {
            protected function saveRowsFromStatement(string $tableName, array $columnInfo, PDOStatement $statement): void {}
        };

        $backup->run();

        $this->assertFileExists($this->filename);
        $this->assertSame(['.', '..', 'backup.json.gz'], scandir($this->directory));
    }

    public function testJsonBackupPublishesArchiveAndRemovesTemporaryFile(): void
    {
        $backup = new JsonBackup($this->filename, 1, \DB::getInstance(), 'runalyze_', '3.2.0');

        $this->assertFileDoesNotExist($this->filename);

        $backup->run();

        $compressed = file_get_contents($this->filename);
        $this->assertIsString($compressed);
        $contents = gzdecode($compressed);
        $this->assertIsString($contents);
        $this->assertStringStartsWith("version=3.2.0\n\n{\"TABLE\":\"runalyze_account\"}\n\n", $contents);
        $this->assertStringContainsString('{"TABLE":"runalyze_sport"}', $contents);
        $this->assertSame(['.', '..', 'backup.json.gz'], scandir($this->directory));
    }

    public function testFailedBackupPreservesExistingArchiveAndRestoresAccountFiltering(): void
    {
        file_put_contents($this->filename, 'existing archive');
        $failure = new PDOException('Backup query failed');
        $pdo = $this->createMock(PDOforRunalyze::class);
        $pdo->expects($this->once())
            ->method('stopAddingAccountID');
        $pdo->expects($this->once())
            ->method('startAddingAccountID');
        $pdo->expects($this->once())
            ->method('query')
            ->with('SHOW COLUMNS FROM runalyze_account')
            ->willThrowException($failure);

        $backup = new JsonBackup($this->filename, 1, $pdo, 'runalyze_', '3.2.0');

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
