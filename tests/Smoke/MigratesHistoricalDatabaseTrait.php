<?php

declare(strict_types=1);

namespace App\Tests\Smoke;

use App\Command\InstallDatabaseCommand;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

trait MigratesHistoricalDatabaseTrait
{
    private const array TABLES_WITHOUT_PREFIX = ['bernard_messages', 'bernard_queues', 'messenger_messages'];

    private Connection $connection;

    private string $prefix;

    protected function setUp(): void
    {
        self::bootKernel([
            'environment' => 'test_empty',
        ]);

        $this->connection = self::getContainer()->get(Connection::class);
        $this->prefix = self::getContainer()->getParameter('app.database_prefix');

        $this->dropAllTables();
    }

    protected function tearDown(): void
    {
        $this->dropAllTables();

        parent::tearDown();
    }

    /**
     * @return array{int, string} exit code and output
     */
    private function migrate(): array
    {
        $this->assertNotNull(self::$kernel);
        $application = new Application(self::$kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();
        $input = new ArrayInput([
            'command' => 'doctrine:migrations:migrate',
        ]);
        $input->setInteractive(false);

        return [$application->run($input, $output), $output->fetch()];
    }

    private function assertMigrationSucceeds(): void
    {
        [$exitCode, $output] = $this->migrate();

        $this->assertSame(0, $exitCode, $output);
    }

    private function import(string $file): void
    {
        $projectDirectory = self::getContainer()->getParameter('kernel.project_dir');
        $statements = self::getContainer()->get(InstallDatabaseCommand::class)
            ->getSqlFileAsArray($projectDirectory . '/' . $file, $this->prefix);

        $this->assertNotEmpty($statements);

        foreach ($statements as $statement) {
            $this->connection->executeStatement($statement);
        }
    }

    private function dropAllTables(): void
    {
        $tables = $this->connection->fetchFirstColumn('SHOW TABLES LIKE "' . $this->prefix . '%"');

        $this->connection->executeStatement('SET foreign_key_checks = 0');

        try {
            foreach ([...$tables, ...self::TABLES_WITHOUT_PREFIX] as $table) {
                $this->connection->executeStatement('DROP TABLE IF EXISTS ' . $this->connection->quoteSingleIdentifier($table));
            }
        } finally {
            $this->connection->executeStatement('SET foreign_key_checks = 1');
        }
    }
}
