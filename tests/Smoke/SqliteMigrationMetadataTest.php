<?php

declare(strict_types=1);

namespace App\Tests\Smoke;

use App\Entity\MigrationVersions;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Version\ExecutionResult;
use Doctrine\Migrations\Version\Version;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;

#[Group('requiresKernel')]
#[Group('requiresDoctrine')]
final class SqliteMigrationMetadataTest extends KernelTestCase
{
    #[WithEnvironmentVariable('TEST_SQLITE_PATH', '')]
    public function testGeneratedSqliteSchemaMatchesSnapshotAndMigrationMetadata(): void
    {
        $directory = sys_get_temp_dir() . '/migration-metadata-' . bin2hex(random_bytes(8));
        new Filesystem()->mkdir($directory);
        $database = $directory . '/database.db';
        $_ENV['TEST_SQLITE_PATH'] = $database;

        try {
            self::bootKernel();
            $container = self::getContainer();
            $connection = $container->get(Connection::class);
            $this->assertSame($database, $connection->getParams()['path']);

            $manager = $container->get(EntityManagerInterface::class);
            new SchemaTool($manager)->createSchema($manager->getMetadataFactory()->getAllMetadata());

            // SQLite has its own generated schema. Compare table and column names,
            // not MariaDB-specific types, indexes or trigger definitions.
            $sql = file_get_contents(dirname(__DIR__, 2) . '/migrations/structure.sql');
            $this->assertIsString($sql);
            preg_match_all('/^CREATE TABLE(?: IF NOT EXISTS)?\s+`([^`]+)`\s*\((.*?)^\)\s*ENGINE=/ims', $sql, $tables, PREG_SET_ORDER);
            $prefix = (string) $container->getParameter('app.database_prefix');
            $expectedTables = [];
            foreach ($tables as [, $tableName, $definition]) {
                // In the test environment Messenger uses in-memory transports.
                if ($tableName === 'messenger_messages') {
                    continue;
                }
                $tableName = str_replace('runalyze_', $prefix, $tableName);
                $expectedTables[] = $tableName;
                preg_match_all('/^\s*`([^`]+)`\s+/m', $definition, $columnNames);
                $expected = $columnNames[1];
                $actual = array_column($connection->fetchAllAssociative('PRAGMA table_info(' . $connection->quoteSingleIdentifier($tableName) . ')'), 'name');
                sort($expected);
                sort($actual);
                $this->assertSame($expected, $actual, $tableName);
            }
            $actualTables = $connection->createSchemaManager()->listTableNames();
            sort($expectedTables);
            sort($actualTables);
            $this->assertSame($expectedTables, $actualTables);

            $table = $prefix . 'migration_versions';
            $columns = $connection->fetchAllAssociative('PRAGMA table_info(' . $connection->quoteSingleIdentifier($table) . ')');
            $this->assertSame(['version', 'executed_at', 'execution_time'], array_column($columns, 'name'));
            $this->assertSame('VARCHAR(191)', strtoupper((string) $columns[0]['type']));
            $this->assertSame(1, (int) $columns[0]['pk']);

            $factory = $container->get('doctrine.migrations.dependency_factory');
            $this->assertInstanceOf(DependencyFactory::class, $factory);
            $storage = $factory->getMetadataStorage();
            $storage->ensureInitialized();
            $this->assertSame($columns, $connection->fetchAllAssociative('PRAGMA table_info(' . $connection->quoteSingleIdentifier($table) . ')'));

            // Doctrine Migrations writes the metadata; the ORM can read the stored values.
            $version = new Version('Runalyze\\Migrations\\Version20990101000000');
            $executedAt = new DateTimeImmutable('2026-12-30 12:00:00');
            $result = new ExecutionResult($version, executedAt: $executedAt);
            $result->setTime(1.25);
            $storage->complete($result);

            $record = $manager->find(MigrationVersions::class, (string) $version);
            $this->assertInstanceOf(MigrationVersions::class, $record);
            $this->assertSame((string) $version, $record->getVersion());
            $this->assertEquals($executedAt, $record->getExecutedAt());
            $this->assertSame(1250, $record->getExecutionTime());
        } finally {
            self::ensureKernelShutdown();
            new Filesystem()->remove($directory);
        }
    }
}
