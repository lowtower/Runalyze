<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Command;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Result;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Command\InstallCheckCommand;
use Symfony\Component\Console\Tester\CommandTester;

final class InstallCheckCommandTest extends TestCase
{
    private Connection&Stub $connection;

    private string $tempRootDirectory;

    private const array REQUIRED_WRITABLE_DIRECTORIES = [
        'data/backup-tool/backup/',
        'data/backup-tool/import/',
        'data/cache/',
        'data/import/',
        'data/poster/',
        'data/sessions/',
        'var/cache/',
        'var/log/',
        'var/poster/',
        'var/queue/',
        'var/tmp/',
    ];

    protected function setUp(): void
    {
        $this->connection = $this->createStub(Connection::class);

        $this->tempRootDirectory = sys_get_temp_dir() . '/install-check-command-test-' . bin2hex(random_bytes(8));
        mkdir($this->tempRootDirectory, 0777, true);
        mkdir($this->tempRootDirectory . '/app', 0777, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempRootDirectory)) {
            $this->removeDirectoryRecursively($this->tempRootDirectory);
        }
    }

    private function removeDirectoryRecursively(string $directory): void
    {
        $items = scandir($directory);
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $directory . '/' . $item;
            if (is_dir($path)) {
                $this->removeDirectoryRecursively($path);
            } else {
                unlink($path);
            }
        }

        rmdir($directory);
    }

    /**
     * @param string[] $directoriesToCreate
     */
    private function createRequiredDirectories(array $directoriesToCreate): void
    {
        foreach ($directoriesToCreate as $relativePath) {
            mkdir($this->tempRootDirectory . '/app/' . $relativePath, 0777, true);
        }
    }

    private function mockPrefixQuery(int $matchingTableCount): void
    {
        $result = $this->createStub(Result::class);
        $result->method('rowCount')
            ->willReturn($matchingTableCount);

        $this->connection
            ->method('executeQuery')
            ->willReturn($result);
    }

    private function createCommand(?Connection $connection = null, string $databasePrefix = 'runalyze_'): InstallCheckCommand
    {
        return new InstallCheckCommand($this->tempRootDirectory . '/app', $databasePrefix, $connection ?? $this->connection);
    }

    public function testCommandConfiguration(): void
    {
        $command = $this->createCommand();

        $this->assertSame('runalyze:install:check', $command->getName());
        $this->assertSame('Check requirements for installing RUNALYZE.', $command->getDescription());
    }

    public function testExecuteAllChecksPassProducesSuccessMessageAndZeroExitCode(): void
    {
        $this->mockPrefixQuery(0);
        $this->createRequiredDirectories(self::REQUIRED_WRITABLE_DIRECTORIES);

        $tester = new CommandTester($this->createCommand());
        $exitCode = $tester->execute([]);

        $this->assertSame(0, $exitCode);
        $display = $tester->getDisplay();
        $this->assertStringContainsString('Check PHP version', $display);
        $this->assertStringContainsString('Check that database prefix is not used', $display);
        $this->assertStringContainsString('Check that directories for cache, log and import are writable', $display);
        $this->assertStringContainsString('All requirements are fulfilled.', $display);
    }

    public function testExecuteReturnsFailureExitCodeWhenPrefixIsAlreadyUsed(): void
    {
        $this->mockPrefixQuery(2);
        $this->createRequiredDirectories(self::REQUIRED_WRITABLE_DIRECTORIES);

        $tester = new CommandTester($this->createCommand());
        $exitCode = $tester->execute([]);

        $this->assertSame(InstallCheckCommand::CHECK_FAILED, $exitCode);
        $display = $tester->getDisplay();
        $this->assertStringContainsString('Maybe RUNALYZE is already installed.', $display);
        $this->assertStringContainsString('Not all requirements are fulfilled, installation not possible.', $display);
    }

    public function testExecuteReportsWarningButStillSucceedsWhenADirectoryIsMissing(): void
    {
        $this->mockPrefixQuery(0);

        $directoriesMinusOne = self::REQUIRED_WRITABLE_DIRECTORIES;
        array_pop($directoriesMinusOne);
        $this->createRequiredDirectories($directoriesMinusOne);

        $tester = new CommandTester($this->createCommand());
        $exitCode = $tester->execute([]);

        $this->assertSame(0, $exitCode);
        $display = $tester->getDisplay();
        $this->assertStringContainsString('Respective directories in data/ and var/ must be writable.', $display);
        $this->assertStringContainsString('There were some warnings, installation may still be possible.', $display);
    }

    public function testExecutePrioritisesErrorMessageOverWarningWhenBothOccur(): void
    {
        $this->mockPrefixQuery(1);

        $directoriesMinusOne = self::REQUIRED_WRITABLE_DIRECTORIES;
        array_pop($directoriesMinusOne);
        $this->createRequiredDirectories($directoriesMinusOne);

        $tester = new CommandTester($this->createCommand());
        $exitCode = $tester->execute([]);

        $this->assertSame(InstallCheckCommand::CHECK_FAILED, $exitCode);
        $display = $tester->getDisplay();
        $this->assertStringContainsString('Not all requirements are fulfilled, installation not possible.', $display);
        $this->assertStringNotContainsString('There were some warnings, installation may still be possible.', $display);
    }

    public function testRepeatedExecutionDoesNotRetainEarlierErrors(): void
    {
        $this->createRequiredDirectories(self::REQUIRED_WRITABLE_DIRECTORIES);

        $used = $this->createStub(Result::class);
        $used->method('rowCount')->willReturn(1);
        $unused = $this->createStub(Result::class);
        $unused->method('rowCount')->willReturn(0);
        $this->connection->method('executeQuery')->willReturn($used, $unused);

        $tester = new CommandTester($this->createCommand());

        $this->assertSame(InstallCheckCommand::CHECK_FAILED, $tester->execute([]));
        $this->assertSame(0, $tester->execute([]));
        $this->assertStringContainsString('All requirements are fulfilled.', $tester->getDisplay());
    }

    public function testExecuteQueriesForTablesMatchingConfiguredDatabasePrefix(): void
    {
        $this->createRequiredDirectories(self::REQUIRED_WRITABLE_DIRECTORIES);

        $result = $this->createStub(Result::class);
        $result->method('rowCount')
            ->willReturn(0);

        // Stays a mock: it has expectations (once, with)
        $connection = $this->createMock(Connection::class);
        $connection
            ->expects($this->once())
            ->method('executeQuery')
            ->with(self::stringContains('custom_prefix_%'))
            ->willReturn($result);

        $tester = new CommandTester($this->createCommand($connection, 'custom_prefix_'));
        $tester->execute([]);
    }

    public function testEvaluatePhpVersionReturnsOkayWhenRunningVersionMeetsRequirement(): void
    {
        $command = new TestableInstallCheckCommand($this->tempRootDirectory . '/app', 'runalyze_', $this->connection);

        $this->assertSame(InstallCheckCommand::OKAY, $command->evaluatePhpVersionPublic(InstallCheckCommand::REQUIRED_PHP_VERSION));
        $this->assertSame(InstallCheckCommand::OKAY, $command->evaluatePhpVersionPublic('8.5.13'));
    }

    public function testEvaluatePhpVersionReturnsErrorWhenRunningVersionIsTooOld(): void
    {
        $command = new TestableInstallCheckCommand($this->tempRootDirectory . '/app', 'runalyze_', $this->connection);

        [$requiredMajor] = explode('.', InstallCheckCommand::REQUIRED_PHP_VERSION);
        $belowRequiredMajor = max(0, ((int) $requiredMajor) - 1);
        $versionOneMajorBelowRequired = $belowRequiredMajor . '.0.0';

        $this->assertSame(InstallCheckCommand::ERROR, $command->evaluatePhpVersionPublic($versionOneMajorBelowRequired));
        $this->assertSame(InstallCheckCommand::ERROR, $command->evaluatePhpVersionPublic('0.1.0'));
    }

    public function testCheckPhpVersionUsesTheActualRunningPhpVersion(): void
    {
        $command = new TestableInstallCheckCommand($this->tempRootDirectory . '/app', 'runalyze_', $this->connection);

        $this->assertSame(InstallCheckCommand::OKAY, $command->checkPhpVersionPublic());
    }

    public function testExecuteFailsOverallWhenPhpVersionCheckReturnsError(): void
    {
        $this->mockPrefixQuery(0);
        $this->createRequiredDirectories(self::REQUIRED_WRITABLE_DIRECTORIES);

        $command = new TestableInstallCheckCommandForcingPhpVersionError($this->tempRootDirectory . '/app', 'runalyze_', $this->connection);

        $tester = new CommandTester($command);
        $exitCode = $tester->execute([]);

        $this->assertSame(InstallCheckCommand::CHECK_FAILED, $exitCode);
        $this->assertStringContainsString('Not all requirements are fulfilled, installation not possible.', $tester->getDisplay());
    }
}

final class TestableInstallCheckCommand extends InstallCheckCommand
{
    public function evaluatePhpVersionPublic(string $runningVersion): int
    {
        return $this->evaluatePhpVersion($runningVersion);
    }

    public function checkPhpVersionPublic(): int
    {
        return $this->checkPhpVersion();
    }
}

final class TestableInstallCheckCommandForcingPhpVersionError extends InstallCheckCommand
{
    protected function checkPhpVersion(): int
    {
        return self::ERROR;
    }
}
