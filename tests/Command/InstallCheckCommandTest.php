<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\InstallCheckCommand;
use App\Component\Installation\InstallationRequirements;
use App\Services\WritableDirectories;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

#[Group('requiresSqlite')]
final class InstallCheckCommandTest extends TestCase
{
    private Connection $connection;

    private string $root;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        $this->root = sys_get_temp_dir() . '/install-check-' . bin2hex(random_bytes(8));
        foreach (WritableDirectories::REQUIRED as $directory) {
            new Filesystem()->mkdir($this->root . '/' . $directory);
        }
    }

    protected function tearDown(): void
    {
        $this->connection->close();
        new Filesystem()->remove($this->root);
    }

    private function tester(string $version = InstallationRequirements::RECOMMENDED_PHP_VERSION, string $prefix = 'runalyze_'): CommandTester
    {
        $requirements = new InstallationRequirements($this->connection, new WritableDirectories($this->root), $prefix, $version);

        $command = new InstallCheckCommand($requirements);
        $application = new Application();
        $application->addCommand($command->__invoke(...));

        return new CommandTester($application->get('runalyze:install:check'));
    }

    public function testTheRunningPhpVersionIsSupported(): void
    {
        $this->assertSame(Command::SUCCESS, $this->tester(PHP_VERSION)->execute([]));
    }

    #[DataProvider('phpVersions')]
    public function testPhpVersionIsEvaluated(string $version, int $exitCode, string $message): void
    {
        $tester = $this->tester($version);
        $this->assertSame($exitCode, $tester->execute([]));
        $this->assertStringContainsString($message, $tester->getDisplay());
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function phpVersions(): iterable
    {
        yield 'recommended release' => ['8.5.14', Command::SUCCESS, 'All requirements are fulfilled.'];
        yield 'later release' => ['8.5.20', Command::SUCCESS, 'All requirements are fulfilled.'];
        yield 'earlier patch' => ['8.5.4', Command::SUCCESS, 'There were some warnings'];
        yield 'older branch' => ['8.4.30', Command::FAILURE, 'installation not possible'];
        yield 'newer branch' => ['8.6.0', Command::FAILURE, 'installation not possible'];
        yield 'branch with the same prefix' => ['8.50.0', Command::FAILURE, 'installation not possible'];
    }

    public function testMissingRequiredDirectoryBlocksInstallationAndIsNamed(): void
    {
        new Filesystem()->remove($this->root . '/var/tmp');
        $tester = $this->tester('8.5.4');

        $exitCode = $tester->execute([]);
        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('var/tmp/', $tester->getDisplay());
        $this->assertStringContainsString('installation not possible', $tester->getDisplay());
        $this->assertDirectoryDoesNotExist($this->root . '/var/tmp');
    }

    public function testLiteralPrefixAppliesToTablesAndViewsOnEveryCheck(): void
    {
        $tester = $this->tester();
        $this->connection->executeStatement('CREATE TABLE runalyzeXexample (id INT)');
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();

        $this->connection->executeStatement('CREATE VIEW runalyze_example AS SELECT id FROM runalyzeXexample');
        $exitCode = $tester->execute([]);
        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertStringContainsString('Maybe RUNALYZE is already installed.', $tester->getDisplay());

        $this->connection->executeStatement('DROP VIEW runalyze_example');
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();
        $this->connection->executeStatement('CREATE TABLE runalyze_example (id INT)');
        $exitCode = $tester->execute([]);
        $this->assertSame(Command::FAILURE, $exitCode);
        $this->assertSame(Command::SUCCESS, $this->tester(prefix: 'other_')->execute([]));
    }
}
