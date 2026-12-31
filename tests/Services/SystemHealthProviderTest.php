<?php

declare(strict_types=1);

namespace App\Tests\Services;

use App\Command\SystemStatusCommand;
use App\Services\Import\PlaceLookup;
use App\Services\Import\TimezoneLookup;
use App\Services\SystemHealthProvider;
use App\Services\WritableDirectories;
use Doctrine\DBAL\Connection;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Metadata\AvailableMigration;
use Doctrine\Migrations\Metadata\AvailableMigrationsList;
use Doctrine\Migrations\Version\MigrationStatusCalculator;
use Doctrine\Migrations\Version\Version;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;

#[Group('default')]
final class SystemHealthProviderTest extends TestCase
{
    public function testStatusContainsOnlyOperationalSummaryValues(): void
    {
        $provider = new SystemHealthProvider($this->availableDatabase(), $this->failedTransport(3), $this->migrations(2), $this->directories(), $this->timezoneLookup(), $this->placeLookup(), '5.0.0', true, null);

        $this->assertSame([
            'version' => '5.0.0',
            'registrationEnabled' => true,
            'databaseAvailable' => true,
            'pendingMigrations' => 2,
            'failedJobs' => 3,
            'unwritableDirectories' => WritableDirectories::REQUIRED,
            'timezoneIndexAvailable' => true,
            'placeIndexAvailable' => true,
            'hostNamesRestricted' => false,
        ], $provider->getStatus());
    }

    public function testDatabaseFailureIsReportedWithoutErrorDetails(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchOne')->willThrowException(new RuntimeException('secret database details'));
        $failedTransport = $this->createMock(CountableTransport::class);
        $failedTransport->expects($this->never())->method('getMessageCount');
        $migrations = $this->createMock(DependencyFactory::class);
        $migrations->expects($this->never())->method('getMigrationStatusCalculator');
        $provider = new SystemHealthProvider($connection, $failedTransport, $migrations, $this->directories(), $this->timezoneLookup(), $this->placeLookup(), '5.0.0', false, null);

        $this->assertSame([
            'version' => '5.0.0',
            'registrationEnabled' => false,
            'databaseAvailable' => false,
            'pendingMigrations' => null,
            'failedJobs' => null,
            'unwritableDirectories' => WritableDirectories::REQUIRED,
            'timezoneIndexAvailable' => true,
            'placeIndexAvailable' => true,
            'hostNamesRestricted' => false,
        ], $provider->getStatus());
    }

    public function testFailedTransportWithoutMessageCountIsReportedAsUnavailable(): void
    {
        $provider = new SystemHealthProvider($this->availableDatabase(), $this->createStub(TransportInterface::class), $this->migrations(0), $this->directories(), $this->timezoneLookup(), $this->placeLookup(), '5.0.0', true, null);

        $this->assertTrue($provider->getStatus()['databaseAvailable']);
        $this->assertNull($provider->getStatus()['failedJobs']);
    }

    public function testUnreadableFailedTransportIsReportedAsUnavailable(): void
    {
        $failedTransport = $this->createStub(CountableTransport::class);
        $failedTransport->method('getMessageCount')->willThrowException(new RuntimeException('missing table'));
        $provider = new SystemHealthProvider($this->availableDatabase(), $failedTransport, $this->migrations(0), $this->directories(), $this->timezoneLookup(), $this->placeLookup(), '5.0.0', true, null);

        $this->assertTrue($provider->getStatus()['databaseAvailable']);
        $this->assertNull($provider->getStatus()['failedJobs']);
    }

    public function testUnreadableMigrationHistoryIsReportedAsUnavailable(): void
    {
        $migrations = $this->createStub(DependencyFactory::class);
        $migrations->method('getMigrationStatusCalculator')->willThrowException(new RuntimeException('outdated metadata'));
        $provider = new SystemHealthProvider($this->availableDatabase(), $this->failedTransport(0), $migrations, $this->directories(), $this->timezoneLookup(), $this->placeLookup(), '5.0.0', true, null);

        $this->assertNull($provider->getStatus()['pendingMigrations']);
    }

    /**
     * @param string|list<string>|null $trustedHosts
     */
    #[DataProvider('trustedHosts')]
    public function testUnrestrictedHostNamesAreReported(string|array|null $trustedHosts, bool $restricted): void
    {
        $provider = new SystemHealthProvider($this->availableDatabase(), $this->failedTransport(0), $this->migrations(0), $this->directories(), $this->timezoneLookup(), $this->placeLookup(), '5.0.0', true, $trustedHosts);

        $this->assertSame($restricted, $provider->getStatus()['hostNamesRestricted']);
    }

    /**
     * @return iterable<string, array{string|list<string>|null, bool}>
     */
    public static function trustedHosts(): iterable
    {
        yield 'not set' => [null, false];
        yield 'empty value' => ['', false];
        yield 'empty list' => [[], false];
        yield 'pattern' => ['^example\.org$', true];
        yield 'list of patterns' => [['^example\.org$'], true];
    }

    public function testCommandDistinguishesUnavailableChecksFromZeroWithoutPrintingConnectionDetails(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchOne')->willThrowException(new RuntimeException('secret database details'));
        $provider = new SystemHealthProvider($connection, $this->failedTransport(0), $this->migrations(0), $this->directories(), $this->timezoneLookup(), $this->placeLookup(), '5.0.0', false, null);
        $tester = $this->statusCommand($provider);

        $this->assertSame(Command::FAILURE, $tester->execute([]));
        $this->assertStringContainsString('Database: unavailable', $tester->getDisplay());
        $this->assertStringContainsString('Pending migrations: unavailable', $tester->getDisplay());
        $this->assertStringContainsString('Failed jobs: unavailable', $tester->getDisplay());
        $this->assertStringContainsString('data/sessions/', $tester->getDisplay());
        $this->assertStringNotContainsString('secret database details', $tester->getDisplay());

        $this->assertSame(Command::FAILURE, $tester->execute([
            '--format' => 'json',
        ]));
        $this->assertStringNotContainsString('secret database details', $tester->getDisplay());
        $this->assertJsonStringEqualsJsonString(json_encode([
            'version' => '5.0.0',
            'environment' => 'prod',
            'phpVersion' => PHP_VERSION,
            'databaseAvailable' => false,
            'pendingMigrations' => null,
            'failedJobs' => null,
            'unwritableDirectories' => WritableDirectories::REQUIRED,
            'timezoneIndexAvailable' => true,
            'placeIndexAvailable' => true,
            'registrationEnabled' => false,
            'hostNamesRestricted' => false,
        ], JSON_THROW_ON_ERROR), $tester->getDisplay());
    }

    #[DataProvider('operationalStates')]
    public function testCommandReportsOperationalState(int $pending, int $failed, bool $missingDirectory, bool $timezoneIndex, bool $placeIndex, int $expected): void
    {
        $root = sys_get_temp_dir() . '/system-status-' . bin2hex(random_bytes(8));
        $filesystem = new Filesystem();
        try {
            foreach (WritableDirectories::REQUIRED as $directory) {
                $filesystem->mkdir($root . '/' . $directory);
            }
            if ($missingDirectory) {
                $filesystem->remove($root . '/var/tmp');
            }
            $provider = new SystemHealthProvider(
                $this->availableDatabase(),
                $this->failedTransport($failed),
                $this->migrations($pending),
                new WritableDirectories($root),
                $this->timezoneLookup($timezoneIndex),
                $this->placeLookup($placeIndex),
                '5.0.0',
                false,
                null,
            );
            $tester = $this->statusCommand($provider);

            $this->assertSame($expected, $tester->execute([]));
            $this->assertStringContainsString('Pending migrations: ' . $pending, $tester->getDisplay());
            $this->assertStringContainsString('Failed jobs: ' . $failed, $tester->getDisplay());
            $this->assertStringContainsString('Timezone index: ' . ($timezoneIndex ? 'available' : 'missing or outdated'), $tester->getDisplay());
            $this->assertStringContainsString('Place index: ' . ($placeIndex ? 'available' : 'missing'), $tester->getDisplay());
            $this->assertSame($expected, $tester->execute([
                '--format' => 'json',
            ]));
            $this->assertJsonStringEqualsJsonString(json_encode($provider->getStatus() + [
                'environment' => 'prod',
                'phpVersion' => PHP_VERSION,
            ], JSON_THROW_ON_ERROR), $tester->getDisplay());
            if ($missingDirectory) {
                $this->assertDirectoryDoesNotExist($root . '/var/tmp');
            }
        } finally {
            $filesystem->remove($root);
        }
    }

    /**
     * @return iterable<string, array{int, int, bool, bool, bool, int}>
     */
    public static function operationalStates(): iterable
    {
        yield 'ready' => [0, 0, false, true, true, Command::SUCCESS];
        yield 'pending migration' => [1, 0, false, true, true, Command::FAILURE];
        yield 'failed job' => [0, 1, false, true, true, Command::FAILURE];
        yield 'missing directory' => [0, 0, true, true, true, Command::FAILURE];
        yield 'missing timezone index' => [0, 0, false, false, true, Command::FAILURE];
        yield 'missing optional place index' => [0, 0, false, true, false, Command::SUCCESS];
    }

    public function testInvalidFormatDoesNotQueryTheDatabase(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->never())->method('fetchOne');
        $provider = new SystemHealthProvider($connection, $this->failedTransport(0), $this->migrations(0), $this->directories(), $this->timezoneLookup(), $this->placeLookup(), '5.0.0', false, null);

        $this->assertSame(Command::INVALID, $this->statusCommand($provider)->execute([
            '--format' => 'xml',
        ]));
    }

    private function statusCommand(SystemHealthProvider $provider): CommandTester
    {
        $application = new Application();
        $command = new SystemStatusCommand($provider, 'prod');
        $application->addCommand($command->__invoke(...));

        return new CommandTester($application->get('runalyze:system:status'));
    }

    private function migrations(int $pending): DependencyFactory
    {
        $newMigrations = [];
        for ($i = 0; $i < $pending; ++$i) {
            $newMigrations[] = new AvailableMigration(new Version('Version' . $i), $this->createStub(AbstractMigration::class));
        }

        $calculator = $this->createStub(MigrationStatusCalculator::class);
        $calculator->method('getNewMigrations')->willReturn(new AvailableMigrationsList($newMigrations));
        $migrations = $this->createStub(DependencyFactory::class);
        $migrations->method('getMigrationStatusCalculator')->willReturn($calculator);

        return $migrations;
    }

    private function directories(): WritableDirectories
    {
        return new WritableDirectories('/not-existing');
    }

    private function timezoneLookup(bool $available = true): TimezoneLookup
    {
        if (! $available) {
            return new TimezoneLookup('/not-existing/timezone.sqlite');
        }

        $lookup = $this->createStub(TimezoneLookup::class);
        $lookup->method('isPossible')->willReturn(true);

        return $lookup;
    }

    private function placeLookup(bool $available = true): PlaceLookup
    {
        $lookup = $this->createStub(PlaceLookup::class);
        $lookup->method('isAvailable')->willReturn($available);

        return $lookup;
    }

    private function availableDatabase(): Connection
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchOne')->willReturn(1);

        return $connection;
    }

    private function failedTransport(int $count): CountableTransport
    {
        $failedTransport = $this->createStub(CountableTransport::class);
        $failedTransport->method('getMessageCount')->willReturn($count);

        return $failedTransport;
    }
}

interface CountableTransport extends TransportInterface, MessageCountAwareInterface {}
