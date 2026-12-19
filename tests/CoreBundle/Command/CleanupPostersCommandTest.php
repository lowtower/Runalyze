<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Command;

use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Command\CleanupCommands;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\FinderFactory;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\FinderFactoryInterface;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidArgumentException;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Exception\DirectoryNotFoundException;
use Symfony\Component\Finder\Finder;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class CleanupPostersCommandTest extends TestCase
{
    private Filesystem $filesystem;

    private string $tempDataDirectory;

    private string $posterPath;

    protected function setUp(): void
    {
        $this->filesystem = new Filesystem();

        $this->tempDataDirectory = sys_get_temp_dir() . '/cleanup-posters-command-test-' . bin2hex(random_bytes(8));
        $this->posterPath = $this->tempDataDirectory . '/poster/';

        mkdir($this->posterPath, 0777, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempDataDirectory)) {
            $this->filesystem->remove($this->tempDataDirectory);
        }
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
        $application->addCommand($commands->posters(...));

        return $application->get('runalyze:cleanup:posters');
    }

    /**
     * @param int $ageInDays how many days ago the file's mtime should be set to
     */
    private function createPosterFile(string $filename, int $ageInDays): string
    {
        $path = $this->posterPath . $filename;
        file_put_contents($path, 'dummy poster content');
        touch($path, time() - ($ageInDays * 86400));

        return $path;
    }

    public function testCommandConfiguration(): void
    {
        $command = $this->createCommand();

        $this->assertSame('runalyze:cleanup:posters', $command->getName());
        $this->assertSame('Cleanup posters older than parameter: poster_storage_period', $command->getDescription());

        $definition = $command->getDefinition();

        $this->assertTrue($definition->hasArgument('days'));
        $this->assertFalse($definition->getArgument('days')->isRequired());
        $this->assertSame('min. age posters', $definition->getArgument('days')->getDescription());
    }

    public function testExecuteUsesProvidedDaysArgumentInsteadOfConfiguredPeriod(): void
    {
        $poster = $this->createPosterFile('poster.png', 25);

        $tester = new CommandTester($this->createCommand());
        $exitCode = $tester->execute([
            'days' => '30',
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('Delete all posters older than 30 days', $tester->getDisplay());
        $this->assertFileExists($poster);
    }

    public function testExecuteFallsBackToConfiguredPosterStoragePeriodWhenDaysArgumentOmitted(): void
    {
        $file = $this->createPosterFile('expired.png', 22);

        $tester = new CommandTester($this->createCommand());
        $exitCode = $tester->execute([]);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('Delete all posters older than 20 days', $tester->getDisplay());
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
        $file = $this->createPosterFile('recent.png', 2);

        $tester = new CommandTester($this->createCommand());
        $exitCode = $tester->execute([
            'days' => '0',
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('Delete all posters older than 20 days', $tester->getDisplay());
        $this->assertFileExists($file);
    }

    public function testExecuteFailsWhenDirectoryDoesNotExist(): void
    {
        $this->filesystem->remove($this->posterPath);

        $tester = new CommandTester($this->createCommand());

        $this->expectException(DirectoryNotFoundException::class);
        $tester->execute([
            'days' => '30',
        ]);
    }

    public function testExecuteReportsZeroDeletedPostersForEmptyDirectory(): void
    {
        $tester = new CommandTester($this->createCommand());
        $exitCode = $tester->execute([
            'days' => '30',
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('0 deleted posters', $tester->getDisplay());
    }

    public function testExecuteDeletesOnlyPngFilesOlderThanGivenDays(): void
    {
        $oldPoster = $this->createPosterFile('old-poster.png', 40);
        $recentPoster = $this->createPosterFile('recent-poster.png', 5);
        $oldNonPngFile = $this->createPosterFile('old-notes.txt', 40);

        $tester = new CommandTester($this->createCommand());
        $exitCode = $tester->execute([
            'days' => '30',
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('1 deleted posters', $tester->getDisplay());

        $this->assertFileDoesNotExist($oldPoster, 'The old .png poster should have been deleted.');
        $this->assertFileExists($recentPoster, 'The recent .png poster must not be deleted.');
        $this->assertFileExists($oldNonPngFile, 'Non-.png files must never be touched, regardless of age.');
    }

    public function testExecuteDeletesMultipleMatchingPostersAndReportsCorrectCount(): void
    {
        $oldPoster1 = $this->createPosterFile('old-poster-1.png', 45);
        $oldPoster2 = $this->createPosterFile('old-poster-2.png', 60);
        $recentPoster = $this->createPosterFile('recent-poster.png', 1);

        $tester = new CommandTester($this->createCommand());
        $exitCode = $tester->execute([
            'days' => '30',
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('2 deleted posters', $tester->getDisplay());

        $this->assertFileDoesNotExist($oldPoster1);
        $this->assertFileDoesNotExist($oldPoster2);
        $this->assertFileExists($recentPoster);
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
