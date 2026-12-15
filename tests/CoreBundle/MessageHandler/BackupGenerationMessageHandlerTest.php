<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\MessageHandler;

use Doctrine\DBAL\Connection;
use PDOException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionObject;
use ReflectionProperty;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Message\BackupGenerationMessage;
use Runalyze\Bundle\CoreBundle\MessageHandler\BackupGenerationMessageHandler;
use Runalyze\Bundle\CoreBundle\Repository\AccountRepository;
use Runalyze\Bundle\CoreBundle\Repository\NotificationRepository;
use Runalyze\Bundle\CoreBundle\Services\AccountMailer;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;

final class BackupGenerationMessageHandlerTest extends KernelTestCase
{
    private AccountRepository&Stub $accountRepositoryMock;

    private NotificationRepository&Stub $notificationRepositoryMock;

    private Connection&Stub $connectionMock;

    private AccountMailer&Stub $accountMailerMock;

    protected function setUp(): void
    {
        $this->accountRepositoryMock = $this->createStub(AccountRepository::class);
        $this->notificationRepositoryMock = $this->createStub(NotificationRepository::class);
        $this->connectionMock = $this->createStub(Connection::class);
        $this->accountMailerMock = $this->createStub(AccountMailer::class);
    }

    private function createHandler(
        ?AccountRepository $accountRepository = null,
        ?NotificationRepository $notificationRepository = null,
        ?AccountMailer $accountMailer = null,
        ?Connection $connection = null,
        ?string $dataDirectory = null
    ): BackupGenerationMessageHandler {
        return new BackupGenerationMessageHandler(
            $accountRepository ?? $this->accountRepositoryMock,
            $notificationRepository ?? $this->notificationRepositoryMock,
            $connection ?? $this->connectionMock,
            $accountMailer ?? $this->accountMailerMock,
            $dataDirectory ?? sys_get_temp_dir(),
            'runalyze_',
            '3.x-test'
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

        $accountMailer = $this->createMock(AccountMailer::class);
        $accountMailer->expects($this->never())
            ->method('sendBackupGeneratedTo');

        $connection = $this->createMock(Connection::class);
        $connection->expects($this->never())->method('fetchAllAssociative');

        $handler = $this->createHandler($accountRepository, $notificationRepository, $accountMailer, $connection);
        $message = new BackupGenerationMessage(42, 'json');

        $handler($message);
    }

    public function testFailedExportDoesNotNotifyAccount(): void
    {
        $this->accountRepositoryMock->method('find')->willReturn(new Account());
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->never())->method('getNativeConnection');
        $connection->expects($this->once())->method('fetchAllAssociative')->willThrowException(new PDOException('Backup query failed'));

        $notificationRepository = $this->createMock(NotificationRepository::class);
        $notificationRepository->expects($this->never())->method('save');

        $accountMailer = $this->createMock(AccountMailer::class);
        $accountMailer->expects($this->never())->method('sendBackupGeneratedTo');

        $filesystem = new Filesystem();
        $directory = sys_get_temp_dir() . '/runalyze-backup-test-' . bin2hex(random_bytes(8));
        $filesystem->mkdir($directory . '/backup-tool/backup');

        try {
            $this->expectException(PDOException::class);
            $this->expectExceptionMessageIsOrContains('Backup query failed');

            ($this->createHandler(
                notificationRepository: $notificationRepository,
                accountMailer: $accountMailer,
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
    public function testRepeatedExportsUseDoctrineConnectionWithoutLegacyTranslator(): void
    {
        $connection = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $this->assertInstanceOf(Connection::class, $connection);

        $filesystem = new Filesystem();
        $directory = sys_get_temp_dir() . '/runalyze-backup-test-' . bin2hex(random_bytes(8));
        $backupDirectory = $directory . '/backup-tool/backup';

        $property = new ReflectionProperty(TranslatorRegistry::class, 'translator');
        $originalTranslator = $property->getValue();

        $firstMarker = 'backup-first-' . bin2hex(random_bytes(8));
        $secondMarker = 'backup-second-' . bin2hex(random_bytes(8));

        $connection->beginTransaction();

        try {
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

            $this->accountRepositoryMock->method('find')->willReturn(new Account(), new Account());

            $notificationRepository = $this->createMock(NotificationRepository::class);
            $notificationRepository->expects($this->exactly(2))->method('save');

            $accountMailer = $this->createMock(AccountMailer::class);
            $accountMailer->expects($this->exactly(2))->method('sendBackupGeneratedTo');

            $handler = $this->createHandler(
                notificationRepository: $notificationRepository,
                accountMailer: $accountMailer,
                connection: $connection,
                dataDirectory: $directory
            );

            $property->setValue(null, null);

            $handler(new BackupGenerationMessage(1, 'json'));
            $this->assertFalse(TranslatorRegistry::has());

            $handler(new BackupGenerationMessage(0, 'sql'));
            $this->assertFalse(TranslatorRegistry::has());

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
            $property->setValue(null, $originalTranslator);
            try {
                $connection->rollBack();
            } finally {
                $filesystem->remove($directory);
            }
        }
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

    public function testGetPathToBackupFilesAppendsExpectedSubdirectory(): void
    {
        $dataDirectory = sys_get_temp_dir();
        $handler = $this->createHandler();

        $reflection = new ReflectionObject($handler);
        $method = $reflection->getMethod('getPathToBackupFiles');

        $result = $method->invoke($handler);

        $this->assertSame(realpath($dataDirectory) . '/backup-tool/backup/', $result);
    }
}
