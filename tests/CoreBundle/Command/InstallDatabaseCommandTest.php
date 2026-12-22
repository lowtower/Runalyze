<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Command;

use Doctrine\DBAL\Connection;
use Runalyze\Bundle\CoreBundle\Command\InstallDatabaseCommand;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpKernel\KernelInterface;

#[\PHPUnit\Framework\Attributes\Group('requiresKernel')]
#[\PHPUnit\Framework\Attributes\Group('requiresDoctrine')]
final class InstallDatabaseCommandTest extends KernelTestCase
{
    protected Connection $Connection;

    protected string $DatabasePrefix;

    protected function setUp(): void
    {
        self::bootKernel([
            'environment' => 'test_empty',
        ]);

        $this->Connection = self::getContainer()->get(Connection::class);
        $this->DatabasePrefix = self::getContainer()->getParameter('database_prefix');

        $this->dropAllTables();
    }

    protected function tearDown(): void
    {
        $this->dropAllTables();

        parent::tearDown();
    }

    protected function dropAllTables(): void
    {
        $query = 'SHOW TABLES LIKE "' . $this->DatabasePrefix . '%"';
        $tables = $this->Connection->executeQuery($query)
            ->fetchFirstColumn();

        if ($tables === []) {
            return;
        }

        $this->Connection->executeStatement('SET foreign_key_checks = 0');
        try {
            foreach ($tables as $table) {
                $quotedTable = $this->Connection->quoteSingleIdentifier($table);
                $this->Connection->executeStatement('DROP TABLE ' . $quotedTable);
            }
        } finally {
            $this->Connection->executeStatement('SET foreign_key_checks = 1');
        }
    }

    public function testMissingStructureFileStopsBeforeExecutingSql(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects($this->never())->method('executeStatement');
        $command = new InstallDatabaseCommand($connection, __DIR__, 'test_');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('contains no executable statements');
        new CommandTester($command)->execute([]);
    }

    public function testExecute(): void
    {
        $this->assertInstanceOf(KernelInterface::class, self::$kernel);
        $application = new Application(self::$kernel);

        $command = $application->find('runalyze:install:database');
        $commandTester = new CommandTester($command);
        $commandTester->execute([]);

        $query = 'SHOW TABLES LIKE "' . $this->DatabasePrefix . '%"';
        $tableCount = count($this->Connection->executeQuery($query)->fetchAllAssociative());

        $this->assertSame(24, $tableCount);
        $this->assertStringContainsString('Database has been successfully initialized.', $commandTester->getDisplay());
    }

    public function testExecuteRequiresAnApplication(): void
    {
        $command = new InstallDatabaseCommand($this->Connection, self::getContainer()->getParameter('kernel.project_dir'), $this->DatabasePrefix);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageIsOrContains('The command requires a console application.');

        new CommandTester($command)->execute([]);
    }
}
