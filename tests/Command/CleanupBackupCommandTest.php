<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\CleanupCommands;
use App\Component\Tool\Backup\FinderFactory;
use App\Component\Tool\Backup\FinderFactoryInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Exception\DirectoryNotFoundException;
use Symfony\Component\Finder\Finder;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class CleanupBackupCommandTest extends TestCase
{
    private Filesystem $filesystem;

    private string $tempDataDirectory;

    private string $backupPath;

    protected function setUp(): void
    {
        $this->filesystem = new Filesystem();

        $this->tempDataDirectory = sys_get_temp_dir() . '/cleanup-backup-command-test-' . bin2hex(random_bytes(8));
        $this->backupPath = $this->tempDataDirectory . '/backup-tool/backup';

        mkdir($this->backupPath, 0777, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempDataDirectory)) {
            $this->filesystem->remove($this->tempDataDirectory);
        }
    }

    public function testImportCleanupOnlyDeletesExpiredUploadFiles(): void
    {
        $commands = new CleanupCommands($this->filesystem, new FinderFactory(), $this->tempDataDirectory, 15, 20);
        $application = new Application();
        $application->addCommand($commands->imports(...));
        $tester = new CommandTester($application->get('runalyze:cleanup:imports'));
        $this->assertSame(Command::SUCCESS, $tester->execute([
            'days' => 1,
        ]));
        $failed = $this->tempDataDirectory . '/import/activity/failed/' . str_repeat('a', 32);
        $pending = $this->tempDataDirectory . '/import/accounts/1/';
        $backup = $this->tempDataDirectory . '/backup-tool/import/';
        $expired = [$pending . 'old.fit', $failed . '/old.fit', $backup . '1-import-20260101-0000-abcd1234.json.gz'];
        $other = $backup . 'unrelated.gz';
        foreach ([...$expired, $other] as $path) {
            $this->filesystem->dumpFile($path, 'old');
            touch($path, time() - 3 * 86400);
        }
        $this->filesystem->dumpFile($pending . 'recent.fit', 'new');
        symlink($other, $pending . 'link.fit');

        $this->assertSame(Command::INVALID, $tester->execute([
            'days' => 0,
        ]));
        $this->assertFileExists($expired[0]);
        $this->assertSame(Command::SUCCESS, $tester->execute([
            'days' => 2,
        ]));
        foreach ($expired as $path) {
            $this->assertFileDoesNotExist($path);
        }
        $this->assertDirectoryDoesNotExist($failed);
        $this->assertFileExists($pending . 'recent.fit');
        $this->assertFileExists($pending . 'link.fit');
        $this->assertFileExists($other);
    }

    private function createCommand(?FinderFactoryInterface $finderFactory = null): Command
    {
        $commands = new CleanupCommands(
            $this->filesystem,
            $finderFactory ?? new FinderFactory(),
            $this->tempDataDirectory,
            15,
            20,
        );

        $application = new Application();
        $application->addCommand($commands->backups(...));

        return $application->get('runalyze:cleanup:backups');
    }

    /**
     * @param int $ageInDays how many days ago the file's mtime should be set to
     */
    private function createBackupFile(string $filename, int $ageInDays): string
    {
        $path = $this->backupPath . '/' . $filename;
        file_put_contents($path, 'dummy backup content');
        touch($path, time() - ($ageInDays * 86400));

        return $path;
    }

    public function testCommandConfiguration(): void
    {
        $command = $this->createCommand();

        $this->assertSame('runalyze:cleanup:backups', $command->getName());
        $this->assertSame('Cleanup user backups older than parameter: backup_storage_period', $command->getDescription());

        $definition = $command->getDefinition();

        $this->assertTrue($definition->hasArgument('days'));
        $this->assertFalse($definition->getArgument('days')->isRequired());
        $this->assertSame('min. age backups', $definition->getArgument('days')->getDescription());
    }

    public function testExecuteUsesProvidedDaysArgumentInsteadOfConfiguredPeriod(): void
    {
        $backup = $this->createBackupFile('backup.gz', 20);

        $tester = new CommandTester($this->createCommand());
        $exitCode = $tester->execute([
            'days' => '30',
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('Delete all backups older than 30 days', $tester->getDisplay());
        $this->assertFileExists($backup);
    }

    public function testExecuteFallsBackToConfiguredBackupStoragePeriodWhenDaysArgumentOmitted(): void
    {
        $file = $this->createBackupFile('expired.gz', 17);

        $tester = new CommandTester($this->createCommand());
        $exitCode = $tester->execute([]);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('Delete all backups older than 15 days', $tester->getDisplay());
        $this->assertFileDoesNotExist($file);
    }

    public function testExecuteRejectsNonNumericDaysArgument(): void
    {
        $tester = new CommandTester($this->createCommand());

        $this->expectException(InvalidArgumentException::class);
        $tester->execute([
            'days' => 'invalid',
        ]);
    }

    public function testExecuteUsesConfiguredPeriodWhenDaysArgumentIsZero(): void
    {
        $file = $this->createBackupFile('recent.gz', 2);

        $tester = new CommandTester($this->createCommand());
        $exitCode = $tester->execute([
            'days' => '0',
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('Delete all backups older than 15 days', $tester->getDisplay());
        $this->assertFileExists($file);
    }

    public function testExecuteFailsWhenDirectoryDoesNotExist(): void
    {
        $this->filesystem->remove($this->backupPath);

        $tester = new CommandTester($this->createCommand());

        $this->expectException(DirectoryNotFoundException::class);
        $tester->execute([
            'days' => '30',
        ]);
    }

    public function testExecuteReportsZeroDeletedBackupsForEmptyDirectory(): void
    {
        $tester = new CommandTester($this->createCommand());
        $exitCode = $tester->execute([
            'days' => '30',
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('0 deleted backups', $tester->getDisplay());
    }

    public function testExecuteDeletesOnlyBackupsAndArchivesOlderThanGivenDays(): void
    {
        $oldBackup = $this->createBackupFile('old-backup.gz', 40);
        $oldArchive = $this->createBackupFile('old-activities.tcx.zip', 40);
        $recentBackup = $this->createBackupFile('recent-backup.gz', 5);
        $recentArchive = $this->createBackupFile('recent-activities.tcx.zip', 5);
        $oldNotes = $this->createBackupFile('old-notes.txt', 40);

        $tester = new CommandTester($this->createCommand());
        $exitCode = $tester->execute([
            'days' => '30',
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('2 deleted backups', $tester->getDisplay());

        $this->assertFileDoesNotExist($oldArchive);
        $this->assertFileExists($recentArchive);
        $this->assertFileDoesNotExist($oldBackup, 'The old .gz backup should have been deleted.');
        $this->assertFileExists($recentBackup, 'The recent .gz backup must not be deleted.');
        $this->assertFileExists($oldNotes, 'Other files must never be touched, regardless of age.');
    }

    public function testExecuteDeletesMultipleMatchingBackupsAndReportsCorrectCount(): void
    {
        $oldBackup1 = $this->createBackupFile('old-backup-1.gz', 45);
        $oldBackup2 = $this->createBackupFile('old-backup-2.gz', 60);
        $recentBackup = $this->createBackupFile('recent-backup.gz', 1);

        $tester = new CommandTester($this->createCommand());
        $exitCode = $tester->execute([
            'days' => '30',
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('2 deleted backups', $tester->getDisplay());

        $this->assertFileDoesNotExist($oldBackup1);
        $this->assertFileDoesNotExist($oldBackup2);
        $this->assertFileExists($recentBackup);
    }

    public function testRepeatedExecutionUsesIndependentFinderCriteria(): void
    {
        $oldBackup = $this->createBackupFile('old-backup.gz', 40);
        $intermediateBackup = $this->createBackupFile('intermediate-backup.gz', 20);
        $recentBackup = $this->createBackupFile('recent-backup.gz', 5);

        $tester = new CommandTester($this->createCommand());
        $this->assertSame(0, $tester->execute([
            'days' => '30',
        ]));

        $this->assertFileDoesNotExist($oldBackup);
        $this->assertFileExists($intermediateBackup);
        $this->assertFileExists($recentBackup);

        $this->assertSame(0, $tester->execute([
            'days' => '10',
        ]));

        $this->assertStringContainsString('1 deleted backups', $tester->getDisplay());
        $this->assertFileDoesNotExist($intermediateBackup);
        $this->assertFileExists($recentBackup);
    }

    public function testExecuteRequestsExactlyOneFinderFromTheFactory(): void
    {
        $finderFactory = $this->createMock(FinderFactoryInterface::class);
        $finderFactory
            ->expects($this->once())
            ->method('create')
            ->willReturn(new Finder());

        $tester = new CommandTester($this->createCommand($finderFactory));
        $tester->execute([
            'days' => '30',
        ]);
    }
}
