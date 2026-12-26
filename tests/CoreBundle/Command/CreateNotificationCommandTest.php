<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Command;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\DefaultSchemaManagerFactory;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Command\CreateNotificationCommand;
use Runalyze\Bundle\CoreBundle\Component\Notifications\MessageType;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Notification;
use Runalyze\Bundle\CoreBundle\Repository\AccountRepository;
use Runalyze\Bundle\CoreBundle\Repository\NotificationRepository;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[\PHPUnit\Framework\Attributes\Group('requiresSqlite')]
final class CreateNotificationCommandTest extends TestCase
{
    private const string TEMPLATE = '../../../tests/CoreBundle/DataFixtures/messages/test-message.yml';

    private Connection $connection;

    private TestableCreateNotificationCommand $command;

    private MockClock $clock;

    protected function setUp(): void
    {
        $configuration = new Configuration();
        $configuration->setSchemaManagerFactory(new DefaultSchemaManagerFactory());

        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ], $configuration);

        $this->createSchema();

        $this->clock = new MockClock('2026-06-15 12:00:00 UTC');
        $this->command = $this->createCommand();
    }

    private function createCommandTester(?TestableCreateNotificationCommand $command = null): CommandTester
    {
        $application = new Application();
        $application->addCommand(($command ?? $this->command)->__invoke(...));

        return new CommandTester($application->get('runalyze:notifications:create'));
    }

    private function createCommand(
        ?AccountRepository $accountRepository = null,
        ?NotificationRepository $notificationRepository = null
    ): TestableCreateNotificationCommand {
        return new TestableCreateNotificationCommand(
            'runalyze_',
            $this->connection,
            $accountRepository ?? $this->createStub(AccountRepository::class),
            $notificationRepository ?? $this->createStub(NotificationRepository::class),
            $this->clock
        );
    }

    protected function tearDown(): void
    {
        $this->connection->close();
    }

    public function testExecuteRejectsUnknownTemplate(): void
    {
        $tester = $this->createCommandTester();

        $this->assertSame(Command::FAILURE, $tester->execute([
            'template' => 'nonexistent-test-notification.yml',
            '--force' => true,
        ]));
        $this->assertStringContainsString('Invalid input: Template must exist', $tester->getDisplay());
        $this->assertCount(0, $this->connection->fetchAllAssociative('SELECT * FROM `runalyze_notification`'));
    }

    public function testExecuteRejectsNonNumericLifetime(): void
    {
        $tester = $this->createCommandTester();

        $this->assertSame(Command::FAILURE, $tester->execute([
            'template' => self::TEMPLATE,
            '--lifetime' => 'invalid',
            '--force' => true,
        ]));
        $this->assertStringContainsString('Lifetime must be an integer.', $tester->getDisplay());
        $this->assertCount(0, $this->connection->fetchAllAssociative('SELECT * FROM `runalyze_notification`'));
    }

    public function testExecuteRejectsInvalidLanguageOptionValues(): void
    {
        $tester = $this->createCommandTester();

        $this->assertSame(Command::FAILURE, $tester->execute([
            'template' => self::TEMPLATE,
            '--lang' => ['de-DE'],
            '--force' => true,
        ]));
        $this->assertStringContainsString('Language keys must be alphabetic strings.', $tester->getDisplay());
    }

    public function testExecuteRejectsInvalidAccountOptionValues(): void
    {
        $tester = $this->createCommandTester();

        $this->assertSame(Command::FAILURE, $tester->execute([
            'template' => self::TEMPLATE,
            '--account' => ['not-an-id'],
            '--force' => true,
        ]));
        $this->assertStringContainsString('Account IDs must be integers.', $tester->getDisplay());
    }

    public function testExecuteMapsTimestampOptionsToIntegerFilters(): void
    {
        $matchingId = $this->insertAccount('de', 1_650_000_000, 1_600_000_000);
        $this->insertAccount('de', 1_450_000_000, 1_600_000_000);

        $tester = $this->createCommandTester();

        $this->assertSame(Command::SUCCESS, $tester->execute([
            'template' => self::TEMPLATE,
            '--last-action-after' => '1500000000',
            '--force' => true,
        ]));

        $rows = $this->connection->fetchAllAssociative('SELECT account_id FROM runalyze_notification');
        $this->assertCount(1, $rows);
        $this->assertSame($matchingId, (int) $rows[0]['account_id']);
    }

    public function testExecuteDoesNotInsertNotificationsWhenConfirmationIsDeclined(): void
    {
        $this->insertAccount('de', 1_650_000_000, 1_600_000_000);

        $tester = $this->createCommandTester();
        $tester->setInputs(['no']);

        $this->assertSame(Command::SUCCESS, $tester->execute([
            'template' => self::TEMPLATE,
        ]));
        $this->assertCount(0, $this->connection->fetchAllAssociative('SELECT * FROM `runalyze_notification`'));
    }

    public function testExecuteCreatesNotificationsOnlyForMatchingLanguages(): void
    {
        $matchingId = $this->insertAccount('de', 1_650_000_000, 1_600_000_000);
        $this->insertAccount('en', 1_650_000_000, 1_600_000_000);

        $tester = $this->createCommandTester();

        $this->assertSame(Command::SUCCESS, $tester->execute([
            'template' => self::TEMPLATE,
            '--lang' => ['de'],
            '--force' => true,
        ]));
        $this->assertStringContainsString('1 notifications have been created.', $tester->getDisplay());

        $rows = $this->connection->fetchAllAssociative('SELECT * FROM `runalyze_notification`');
        $this->assertCount(1, $rows);
        $this->assertSame($matchingId, (int) $rows[0]['account_id']);
        $this->assertSame(self::TEMPLATE, $rows[0]['data']);
        $this->assertSame($this->clock->now()->getTimestamp(), (int) $rows[0]['createdAt']);
        $this->assertNull($rows[0]['expirationAt']);
    }

    public function testExecuteUsesOneClockTimestampPerBulkCreationAndSupportsZeroLifetime(): void
    {
        $this->insertAccount('de', 1_650_000_000, 1_600_000_000);
        $this->insertAccount('en', 1_650_000_000, 1_600_000_000);
        $tester = $this->createCommandTester();

        $this->assertSame(Command::SUCCESS, $tester->execute([
            'template' => self::TEMPLATE,
            '--lifetime' => '0',
            '--force' => true,
        ]));

        $now = $this->clock->now()->getTimestamp();
        $rows = $this->connection->fetchAllAssociative('SELECT createdAt, expirationAt FROM runalyze_notification ORDER BY id');
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertSame($now, (int) $row['createdAt']);
            $this->assertSame($now, (int) $row['expirationAt']);
        }

        $this->clock->sleep(1);
        $this->assertSame(Command::SUCCESS, $tester->execute([
            'template' => self::TEMPLATE,
            '--force' => true,
        ]));

        $this->assertSame([$now, $now, $now + 1, $now + 1], array_map(intval(...), $this->connection->fetchFirstColumn('SELECT createdAt FROM runalyze_notification ORDER BY id')));
    }

    public function testExecuteCreatesNotificationsForExplicitExistingAccountsOnly(): void
    {
        $account = new Account(0);
        $accountRepository = $this->createMock(AccountRepository::class);
        $accountRepository
            ->expects($this->exactly(2))
            ->method('find')
            ->willReturnMap([
                ['1', null, null, $account],
                ['2', null, null, null],
            ]);

        $notificationRepository = $this->createMock(NotificationRepository::class);
        $notificationRepository
            ->expects($this->once())
            ->method('save')
            ->willReturnCallback(function (Notification $notification) use ($account): void {
                $this->assertSame($account, $notification->getAccount());
                $this->assertSame(self::TEMPLATE, $notification->getData());
                $this->assertSame($this->clock->now()->getTimestamp(), $notification->getCreatedAt());
                $this->assertSame($this->clock->now()->getTimestamp() + 2 * 86400, $notification->getExpirationAt());
            });

        $tester = $this->createCommandTester($this->createCommand($accountRepository, $notificationRepository));

        $this->assertSame(Command::SUCCESS, $tester->execute([
            'template' => self::TEMPLATE,
            '--account' => ['1', '2'],
            '--lifetime' => '2',
            '--force' => true,
        ]));
        $this->assertStringContainsString('1 notifications have been created.', $tester->getDisplay());
        $this->assertCount(0, $this->connection->fetchAllAssociative('SELECT * FROM `runalyze_notification`'));
    }

    private function createSchema(): void
    {
        $this->connection->executeStatement(
            'CREATE TABLE `runalyze_account` (
                `id` INTEGER PRIMARY KEY AUTOINCREMENT,
                `language` TEXT,
                `lastaction` INTEGER,
                `registerdate` INTEGER
            )'
        );

        $this->connection->executeStatement(
            'CREATE TABLE `runalyze_notification` (
                `id` INTEGER PRIMARY KEY AUTOINCREMENT,
                `messageType` INTEGER,
                `createdAt` INTEGER,
                `expirationAt` INTEGER,
                `data` TEXT,
                `account_id` INTEGER
            )'
        );
    }

    private function insertAccount(string $language, int $lastAction, int $registerDate): int
    {
        $this->connection->executeStatement(
            'INSERT INTO `runalyze_account` (`language`, `lastaction`, `registerdate`) VALUES (?, ?, ?)',
            [$language, $lastAction, $registerDate]
        );

        return (int) $this->connection->lastInsertId();
    }

    private function createNotification(): Notification&Stub
    {
        $notification = $this->createStub(Notification::class);
        $notification->method('getMessageType')
            ->willReturn(MessageType::TemplateBased);
        $notification->method('getCreatedAt')
            ->willReturn(1_700_000_000);
        $notification->method('getExpirationAt')
            ->willReturn(1_700_100_000);
        $notification->method('getData')
            ->willReturn('{"foo":"bar"}');

        return $notification;
    }

    public function testInsertsOneNotificationPerMatchingAccountWithNoFilters(): void
    {
        $this->insertAccount('de', 1_650_000_000, 1_600_000_000);
        $this->insertAccount('en', 1_650_000_000, 1_600_000_000);
        $this->insertAccount('fr', 1_650_000_000, 1_600_000_000);

        $notification = $this->createNotification();

        $affectedRows = $this->command->insertNotificationsWithSubqueryPublic(
            $notification,
            [],
            [],
            null,
            null,
            null,
            null
        );

        $this->assertSame(3, $affectedRows);

        $insertedRows = $this->connection->fetchAllAssociative('SELECT * FROM `runalyze_notification`');
        $this->assertCount(3, $insertedRows);

        foreach ($insertedRows as $row) {
            $this->assertSame(1, (int) $row['messageType']);
            $this->assertSame(1_700_000_000, (int) $row['createdAt']);
            $this->assertSame(1_700_100_000, (int) $row['expirationAt']);
            $this->assertSame('{"foo":"bar"}', $row['data']);
        }

        $notifiedAccountIds = array_map(static fn (array $row): int => (int) $row['account_id'], $insertedRows);
        sort($notifiedAccountIds);
        $this->assertSame([1, 2, 3], $notifiedAccountIds);
    }

    public function testInsertsOnlyForAccountsMatchingLanguageFilter(): void
    {
        $this->insertAccount('de', 1_650_000_000, 1_600_000_000);
        $germanAccountId = (int) $this->connection->lastInsertId();
        $this->insertAccount('en', 1_650_000_000, 1_600_000_000);

        $affectedRows = $this->command->insertNotificationsWithSubqueryPublic(
            $this->createNotification(),
            ['de'],
            [],
            null,
            null,
            null,
            null
        );

        $this->assertSame(1, $affectedRows);

        $insertedRows = $this->connection->fetchAllAssociative('SELECT * FROM `runalyze_notification`');
        $this->assertCount(1, $insertedRows);
        $this->assertSame($germanAccountId, (int) $insertedRows[0]['account_id']);
    }

    public function testExcludeLangTakesPrecedenceOverLang(): void
    {
        $this->insertAccount('de', 1_650_000_000, 1_600_000_000);
        $this->insertAccount('en', 1_650_000_000, 1_600_000_000);
        $englishAccountId = (int) $this->connection->lastInsertId();

        $affectedRows = $this->command->insertNotificationsWithSubqueryPublic(
            $this->createNotification(),
            ['de'],
            ['de'],
            null,
            null,
            null,
            null
        );

        $this->assertSame(1, $affectedRows);

        $insertedRows = $this->connection->fetchAllAssociative('SELECT * FROM `runalyze_notification`');
        $this->assertCount(1, $insertedRows);
        $this->assertSame($englishAccountId, (int) $insertedRows[0]['account_id']);
    }

    public function testFiltersByLastActionAndRegistrationDateRange(): void
    {
        // Should match: within both ranges.
        $matchingId = $this->insertAccount('de', 1_650_000_000, 1_600_000_000);
        // Should NOT match: lastaction too old.
        $this->insertAccount('de', 1_000_000_000, 1_600_000_000);
        // Should NOT match: registerdate too recent.
        $this->insertAccount('de', 1_650_000_000, 1_690_000_000);

        $affectedRows = $this->command->insertNotificationsWithSubqueryPublic(
            $this->createNotification(),
            [],
            [],
            1_660_000_000, // lastActionBefore
            1_640_000_000, // lastActionAfter
            1_650_000_000, // registrationBefore
            1_500_000_000  // registrationAfter
        );

        $this->assertSame(1, $affectedRows);

        $insertedRows = $this->connection->fetchAllAssociative('SELECT * FROM `runalyze_notification`');
        $this->assertCount(1, $insertedRows);
        $this->assertSame($matchingId, (int) $insertedRows[0]['account_id']);
    }

    public function testReturnsZeroWhenNoAccountsMatch(): void
    {
        $this->insertAccount('de', 1_650_000_000, 1_600_000_000);

        $affectedRows = $this->command->insertNotificationsWithSubqueryPublic(
            $this->createNotification(),
            ['fr'], // no French accounts exist
            [],
            null,
            null,
            null,
            null
        );

        $this->assertSame(0, $affectedRows);
        $this->assertCount(0, $this->connection->fetchAllAssociative('SELECT * FROM `runalyze_notification`'));
    }
}

final class TestableCreateNotificationCommand extends CreateNotificationCommand
{
    /**
     * @param list<string> $lang
     * @param list<string> $excludeLang
     */
    public function insertNotificationsWithSubqueryPublic(
        Notification $notification,
        array $lang,
        array $excludeLang,
        ?int $lastActionBefore,
        ?int $lastActionAfter,
        ?int $registrationBefore,
        ?int $registrationAfter
    ): int {
        return $this->insertNotificationsWithSubquery(
            $notification,
            $lang,
            $excludeLang,
            $lastActionBefore,
            $lastActionAfter,
            $registrationBefore,
            $registrationAfter
        );
    }
}
