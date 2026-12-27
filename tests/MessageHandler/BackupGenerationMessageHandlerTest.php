<?php

declare(strict_types=1);

namespace App\Tests\MessageHandler;

use App\Entity\Account;
use App\Entity\Notification;
use App\Message\BackupGenerationMessage;
use App\Message\BackupReadyMail;
use App\MessageHandler\BackupGenerationMessageHandler;
use App\Repository\AccountRepository;
use App\Repository\NotificationRepository;
use App\Services\Activity\ActivityArchive;
use App\Services\Activity\ActivityPresentationContextFactory;
use App\Services\Configuration\ConfigurationManager;
use App\Tests\Fake\FakeTranslator;
use App\Tests\Fixture\MariaDbAccountFixture;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Result;
use Generator;
use InvalidArgumentException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\Stub;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

final class BackupGenerationMessageHandlerTest extends KernelTestCase
{
    private AccountRepository&Stub $accountRepositoryMock;

    private NotificationRepository&Stub $notificationRepositoryMock;

    private Connection&Stub $connectionMock;

    private MessageBusInterface&Stub $busMock;

    private MockClock $clock;

    protected function setUp(): void
    {
        $this->accountRepositoryMock = $this->createStub(AccountRepository::class);
        $this->notificationRepositoryMock = $this->createStub(NotificationRepository::class);
        $this->connectionMock = $this->createStub(Connection::class);
        $this->busMock = $this->createStub(MessageBusInterface::class);
        $this->busMock->method('dispatch')->willReturnCallback(static fn (object $message): Envelope => new Envelope($message));
        $this->clock = new MockClock('2026-06-15 12:00:00 UTC');
    }

    private function createHandler(
        ?AccountRepository $accountRepository = null,
        ?NotificationRepository $notificationRepository = null,
        ?MessageBusInterface $bus = null,
        ?Connection $connection = null,
        ?string $dataDirectory = null
    ): BackupGenerationMessageHandler {
        return new BackupGenerationMessageHandler(
            $accountRepository ?? $this->accountRepositoryMock,
            $notificationRepository ?? $this->notificationRepositoryMock,
            $connection ?? $this->connectionMock,
            $bus ?? $this->busMock,
            $dataDirectory ?? sys_get_temp_dir(),
            'runalyze_',
            '3.x-test',
            $this->clock,
            new ActivityArchive(
                $connection ?? $this->connectionMock,
                new ActivityPresentationContextFactory(
                    $connection ?? $this->connectionMock,
                    $this->createStub(ConfigurationManager::class),
                    new FakeTranslator(),
                    'runalyze_'
                ),
                new FakeTranslator(),
                'runalyze_',
                new Filesystem()
            )
        );
    }

    public function testInvokeReturnsEarlyWhenAccountIsNotFound(): void
    {
        $accountRepository = $this->createMock(AccountRepository::class);
        $accountRepository
            ->expects($this->once())
            ->method('find')
            ->with(42)
            ->willReturn(null);

        $notificationRepository = $this->createMock(NotificationRepository::class);
        $notificationRepository->expects($this->never())
            ->method('save');

        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects($this->never())
            ->method('dispatch');

        $connection = $this->createMock(Connection::class);
        $connection->expects($this->never())->method('executeQuery');

        $handler = $this->createHandler($accountRepository, $notificationRepository, $bus, $connection);
        $message = new BackupGenerationMessage(42, 'json');

        $handler($message);
    }

    public function testFailedExportDoesNotNotifyAccount(): void
    {
        $this->accountRepositoryMock->method('find')->willReturn(new Account(1_700_000_000));
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->once())->method('executeQuery')->willThrowException(new PDOException('Backup query failed'));

        $notificationRepository = $this->createMock(NotificationRepository::class);
        $notificationRepository->expects($this->never())->method('save');

        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects($this->never())->method('dispatch');

        $filesystem = new Filesystem();
        $directory = sys_get_temp_dir() . '/runalyze-backup-test-' . bin2hex(random_bytes(8));
        $filesystem->mkdir($directory . '/backup-tool/backup');

        try {
            $this->expectException(PDOException::class);
            $this->expectExceptionMessageIsOrContains('Backup query failed');

            ($this->createHandler(
                notificationRepository: $notificationRepository,
                bus: $bus,
                connection: $connection,
                dataDirectory: $directory
            ))(new BackupGenerationMessage(42, 'json'));
        } finally {
            $filesystem->remove($directory);
        }
    }

    #[Group('requiresKernel')]
    #[Group('requiresDoctrine')]
    #[Group('dependsOnOldDatabase')]
    public function testRepeatedExportsUseDoctrineConnection(): void
    {
        $connection = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $this->assertInstanceOf(Connection::class, $connection);

        $filesystem = new Filesystem();
        $directory = sys_get_temp_dir() . '/runalyze-backup-test-' . bin2hex(random_bytes(8));
        $backupDirectory = $directory . '/backup-tool/backup';

        $firstMarker = 'backup-first-' . bin2hex(random_bytes(8));
        $secondMarker = 'backup-second-' . bin2hex(random_bytes(8));

        $connection->beginTransaction();

        try {
            MariaDbAccountFixture::replaceLegacyAccounts($connection);
            $filesystem->mkdir($backupDirectory);
            $connection->insert('runalyze_conf', [
                'accountid' => 1,
                'category' => 'test',
                '`key`' => 'BACKUP_SCOPE_A',
                '`value`' => $firstMarker,
            ]);
            $connection->insert('runalyze_conf', [
                'accountid' => 0,
                'category' => 'test',
                '`key`' => 'BACKUP_SCOPE_B',
                '`value`' => $secondMarker,
            ]);

            $this->accountRepositoryMock->method('find')->willReturn(new Account(1_700_000_000), new Account(1_700_000_000));

            $notificationRepository = $this->createMock(NotificationRepository::class);
            $notificationRepository->expects($this->exactly(2))
                ->method('save')
                ->willReturnCallback(function (Notification $notification): void {
                    $this->assertSame($this->clock->now()->getTimestamp(), $notification->getCreatedAt());
                    $this->assertSame($this->clock->now()->getTimestamp() + 5 * 86400, $notification->getExpirationAt());
                });

            $bus = $this->createMock(MessageBusInterface::class);
            $bus->expects($this->exactly(2))->method('dispatch')->willReturnCallback(static fn (object $message): Envelope => new Envelope($message));

            $handler = $this->createHandler(
                notificationRepository: $notificationRepository,
                bus: $bus,
                connection: $connection,
                dataDirectory: $directory
            );

            $handler(new BackupGenerationMessage(1, 'json'));

            $this->clock->sleep(1);
            $handler(new BackupGenerationMessage(0, 'sql'));

            $json = $this->readBackup($backupDirectory . '/1-runalyze-backup-*.json.gz');
            $sql = $this->readBackup($backupDirectory . '/0-runalyze-backup-*.sql.gz');

            $this->assertStringContainsString('"value":"' . $firstMarker . '"', $json);
            $this->assertStringNotContainsString($secondMarker, $json);
            $this->assertStringContainsString($secondMarker, $sql);
            $this->assertStringNotContainsString($firstMarker, $sql);

            $rows = array_values(array_filter(explode("\n", $json), static fn (string $line): bool => str_contains($line, $firstMarker)));
            $this->assertCount(1, $rows);
            $decoded = json_decode($rows[0], true, flags: JSON_THROW_ON_ERROR);
            $this->assertIsArray($decoded);
            $row = reset($decoded);
            $this->assertIsArray($row);
            $this->assertArrayNotHasKey(0, $row);
            $this->assertArrayNotHasKey('accountid', $row);
        } finally {
            try {
                $connection->rollBack();
            } finally {
                $filesystem->remove($directory);
            }
        }
    }

    public function testConsecutiveAccountsAreHandledIndependently(): void
    {
        $accountA = $this->createConfiguredStub(Account::class, [
            'getId' => 1,
        ]);
        $accountB = $this->createConfiguredStub(Account::class, [
            'getId' => 2,
        ]);

        $accountRepository = $this->createMock(AccountRepository::class);
        $accountRepository->expects($this->exactly(2))
            ->method('find')
            ->willReturnMap([
                [1, $accountA],
                [2, $accountB],
            ]);

        $connection = $this->createMock(Connection::class);
        $connection->expects($this->exactly(40))
            ->method('executeQuery')
            ->willReturnCallback(function (string $query, array $params): Result {
                $result = $this->createStub(Result::class);
                $result->method('iterateAssociative')->willReturn((static function () use ($params): Generator {
                    yield [
                        'id' => 1,
                        'accountid' => $params[0],
                        'value' => 'scope-' . $params[0],
                    ];
                })());

                return $result;
            });

        $notificationRepository = $this->createMock(NotificationRepository::class);
        $notificationRepository->expects($this->exactly(2))->method('save');

        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects($this->exactly(2))->method('dispatch')->willReturnCallback(static fn (object $message): Envelope => new Envelope($message));

        $filesystem = new Filesystem();
        $directory = sys_get_temp_dir() . '/runalyze-backup-test-' . bin2hex(random_bytes(8));
        $filesystem->mkdir($directory . '/backup-tool/backup');

        try {
            $handler = $this->createHandler(
                accountRepository: $accountRepository,
                notificationRepository: $notificationRepository,
                bus: $bus,
                connection: $connection,
                dataDirectory: $directory
            );

            $handler(new BackupGenerationMessage(1, 'json'));
            $handler(new BackupGenerationMessage(2, 'json'));

            $first = $this->readBackup($directory . '/backup-tool/backup/1-*.json.gz');
            $second = $this->readBackup($directory . '/backup-tool/backup/2-*.json.gz');
            $this->assertStringContainsString('scope-1', $first);
            $this->assertStringNotContainsString('scope-2', $first);
            $this->assertStringContainsString('scope-2', $second);
            $this->assertStringNotContainsString('scope-1', $second);
        } finally {
            $filesystem->remove($directory);
        }
    }

    public function testFailureDoesNotPreventSubsequentSuccessfulInvocation(): void
    {
        $account = $this->createConfiguredStub(Account::class, [
            'getId' => 1,
        ]);

        $accountRepository = $this->createStub(AccountRepository::class);
        $accountRepository->method('find')->willReturn($account);

        $callCount = 0;
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->exactly(21))
            ->method('executeQuery')
            ->willReturnCallback(function () use (&$callCount): Result {
                ++$callCount;
                if ($callCount === 1) {
                    throw new PDOException('First run fails');
                }

                $result = $this->createStub(Result::class);
                $result->method('iterateAssociative')->willReturn((static function (): Generator {
                    yield [
                        'id' => 1,
                        'accountid' => 1,
                        'value' => 'test',
                    ];
                })());

                return $result;
            });

        $notificationRepository = $this->createMock(NotificationRepository::class);
        $notificationRepository->expects($this->once())->method('save');

        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects($this->once())->method('dispatch')->willReturnCallback(static fn (object $message): Envelope => new Envelope($message));

        $filesystem = new Filesystem();
        $directory = sys_get_temp_dir() . '/runalyze-backup-test-' . bin2hex(random_bytes(8));
        $filesystem->mkdir($directory . '/backup-tool/backup');

        try {
            $handler = $this->createHandler(
                accountRepository: $accountRepository,
                notificationRepository: $notificationRepository,
                bus: $bus,
                connection: $connection,
                dataDirectory: $directory
            );

            try {
                $handler(new BackupGenerationMessage(1, 'json'));
                $this->fail('Expected PDOException was not thrown');
            } catch (PDOException) {
            }

            $handler(new BackupGenerationMessage(1, 'json'));

            $this->assertCount(1, glob($directory . '/backup-tool/backup/*.json.gz') ?: []);
        } finally {
            $filesystem->remove($directory);
        }
    }

    #[DataProvider('activityExportTypes')]
    public function testExportOfAllActivitiesNotifiesTheAccount(string $exportType, string $filenamePattern): void
    {
        $this->accountRepositoryMock->method('find')->willReturn(new Account(1_700_000_000));
        $notificationRepository = $this->createMock(NotificationRepository::class);
        $notificationRepository->expects($this->once())->method('save');
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects($this->once())
            ->method('dispatch')
            ->with($this->isInstanceOf(BackupReadyMail::class))
            ->willReturnCallback(static fn (object $message): Envelope => new Envelope($message));

        $filesystem = new Filesystem();
        $directory = sys_get_temp_dir() . '/runalyze-backup-test-' . bin2hex(random_bytes(8));
        $filesystem->mkdir($directory . '/backup-tool/backup');

        try {
            ($this->createHandler(
                notificationRepository: $notificationRepository,
                bus: $bus,
                dataDirectory: $directory
            ))(new BackupGenerationMessage(1, $exportType));

            $files = glob($directory . '/backup-tool/backup/*') ?: [];
            $this->assertCount(1, $files);
            $this->assertMatchesRegularExpression($filenamePattern, basename($files[0]));
            $this->assertStringStartsWith('PK', (string) file_get_contents($files[0]));
        } finally {
            $filesystem->remove($directory);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function activityExportTypes(): iterable
    {
        yield 'TCX' => ['tcx', '/^1-runalyze-backup-20260615-1200-3\.x-test-[0-9a-f]{8}\.tcx\.zip$/'];
        yield 'GPX' => ['gpx', '/^1-runalyze-backup-20260615-1200-3\.x-test-[0-9a-f]{8}\.gpx\.zip$/'];
    }

    public function testUnknownExportTypeIsRejected(): void
    {
        $this->accountRepositoryMock->method('find')->willReturn(new Account(1_700_000_000));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Unknown export type "xml".');

        ($this->createHandler())(new BackupGenerationMessage(1, 'xml'));
    }

    private function readBackup(string $pattern): string
    {
        $files = glob($pattern);
        $this->assertIsArray($files);
        $this->assertCount(1, $files);

        $compressed = file_get_contents($files[0]);
        $this->assertIsString($compressed);

        $contents = gzdecode($compressed);
        $this->assertIsString($contents);

        return $contents;
    }
}
