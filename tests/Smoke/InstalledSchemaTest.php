<?php

declare(strict_types=1);

namespace App\Tests\Smoke;

use App\Component\Installation\DatabaseInitializer;
use App\Component\Unit\PaceUnit;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('requiresKernel')]
#[Group('requiresDoctrine')]
final class InstalledSchemaTest extends KernelTestCase
{
    use MigratesHistoricalDatabaseTrait;

    private const string INSTALLED_2026 = 'tests/fixtures/historical/2026-10-01/';

    /**
     * @param list<string> $files
     */
    #[DataProvider('provideHistoricalDatabases')]
    public function testUpgradedDatabaseHasTheSchemaOfAFreshInstallation(array $files): void
    {
        $this->import(DatabaseInitializer::DATABASE_STRUCTURE_FILE);
        $installedSchema = $this->describeSchema();
        $this->assertCount(31, $installedSchema['tables']);
        $this->assertCount(4, $installedSchema['checks']);
        $this->dropAllTables();

        foreach ($files as $file) {
            $this->import($file);
        }

        $this->assertMigrationSucceeds();

        $this->assertSame($installedSchema, $this->describeSchema());
        $this->assertSame(['utf8mb4'], $this->characterSets());
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function provideHistoricalDatabases(): iterable
    {
        yield 'upgraded since 2016' => [['tests/fixtures/historical/2016-08-09/structure.sql']];
        yield 'installed with v4.3.0' => [['tests/fixtures/historical/4.3.0/structure.sql', 'tests/fixtures/historical/4.3.0/migration-history.sql']];
        yield 'installed with v4.3.0_modernised' => [['tests/fixtures/historical/4.3.0-modernised/structure.sql', 'tests/fixtures/historical/4.3.0-modernised/migration-history.sql']];
        yield 'installed in October 2026' => [[self::INSTALLED_2026 . 'structure.sql', self::INSTALLED_2026 . 'migration-history.sql']];
    }

    public function testPaceUnitsOfAnInstalledDatabaseAreKept(): void
    {
        $this->importInstalledDatabase();
        $this->insertSport('Running', 'min/km');
        $this->insertSport('Rowing', (string) PaceUnit::SecondsPer500m->value);

        $this->assertMigrationSucceeds();

        $this->assertEquals([
            'Running' => PaceUnit::SecondsPerKilometer->value,
            'Rowing' => PaceUnit::SecondsPer500m->value,
        ], $this->connection->fetchAllKeyValue('SELECT `name`, `speed` FROM `' . $this->prefix . 'sport` ORDER BY `id`'));
    }

    public function testDuplicateInternalSportsAreReportedBeforeTheSportsAreChanged(): void
    {
        $this->importInstalledDatabase();
        $this->insertSport('Road bike', '6', 3);
        $this->insertSport('Mountain bike', '6', 3);

        [$exitCode, $output] = $this->migrate();

        $this->assertNotSame(0, $exitCode);
        $this->assertStringContainsString('account1:Roadbike,Mountainbike', (string) preg_replace('/\s+/', '', $output));
        $this->assertSame('varchar(10)', $this->connection->fetchOne(
            "SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'speed'",
            [$this->prefix . 'sport']
        ));
    }

    public function testInvalidAdditionalSplitsAreReported(): void
    {
        $this->importInstalledDatabase();
        $this->insertSport('Running', '0');
        $this->connection->insert('`' . $this->prefix . 'training`', [
            'id' => 7,
            'sportid' => 1,
            '`time`' => 1700000000,
            's' => 1800,
            'accountid' => 1,
            'splits_additional' => '{broken',
        ]);

        [$exitCode, $output] = $this->migrate();

        $this->assertNotSame(0, $exitCode);
        $this->assertStringContainsString('notvalidJSON:7', (string) preg_replace('/\s+/', '', $output));
    }

    public function testEntitiesUseTheDeleteRulesOfTheInstalledSchema(): void
    {
        $this->import(DatabaseInitializer::DATABASE_STRUCTURE_FILE);
        $manager = self::getContainer()->get(EntityManagerInterface::class);
        $mappedSchema = new SchemaTool($manager)->getSchemaFromMetadata($manager->getMetadataFactory()->getAllMetadata());
        $mappedRules = [];

        foreach ($mappedSchema->getTables() as $table) {
            foreach ($table->getForeignKeys() as $foreignKey) {
                $column = $foreignKey->getReferencingColumnNames()[0]->toString();
                $mappedRules[trim($table->getObjectName()->toString(), '"`') . '.' . trim($column, '"`')] = $foreignKey->getOnDeleteAction()->value;
            }
        }

        $installedRules = [];

        foreach ($this->describeSchema()['foreign keys'] as $foreignKey) {
            $installedRules[$foreignKey['TABLE_NAME'] . '.' . $foreignKey['COLUMN_NAME']] = $foreignKey['DELETE_RULE'];
        }

        ksort($installedRules);
        $comparableRules = array_intersect_key($mappedRules, $installedRules);
        ksort($comparableRules);

        $this->assertCount(31, $installedRules);
        $this->assertSame($installedRules, $comparableRules);
    }

    public function testAccountDeletionCleansLegacyRowsAndKeepsOtherAccounts(): void
    {
        $this->import('migrations/structure.sql');

        foreach ([1, 2] as $accountId) {
            $this->connection->insert('`' . $this->prefix . 'account`', [
                'id' => $accountId,
                'username' => 'account-' . $accountId,
                'mail' => 'account-' . $accountId . '@example.invalid',
            ]);
            $rows = [
                'conf' => [
                    'category' => 'general',
                    '`key`' => 'fixture',
                    '`value`' => '1',
                ],
                'dataset' => [
                    'keyid' => 1,
                ],
                'plugin' => [
                    '`key`' => 'fixture',
                ],
                'sport' => [
                    'id' => $accountId,
                    'name' => 'Running',
                ],
                'type' => [
                    'id' => $accountId,
                    'name' => 'Training',
                    'sportid' => $accountId,
                ],
                'training' => [
                    'id' => $accountId,
                    'sportid' => $accountId,
                    'typeid' => $accountId,
                    '`time`' => 1700000000,
                    's' => 60,
                ],
                'user' => [
                    '`time`' => 1700000000,
                ],
                'tag' => [
                    'tag' => 'fixture',
                ],
            ];
            foreach ($rows as $table => $row) {
                $this->connection->insert($this->connection->quoteSingleIdentifier($this->prefix . $table), $row + [
                    'accountid' => $accountId,
                ]);
            }
        }

        $this->connection->delete('`' . $this->prefix . 'account`', [
            'id' => 1,
        ]);
        foreach (['conf', 'dataset', 'plugin', 'sport', 'type', 'training', 'user', 'tag'] as $table) {
            $accounts = $this->connection->fetchFirstColumn('SELECT accountid FROM ' . $this->connection->quoteSingleIdentifier($this->prefix . $table));
            $this->assertSame([2], array_map(intval(...), $accounts), $table);
        }
    }

    private function importInstalledDatabase(): void
    {
        $this->import(self::INSTALLED_2026 . 'structure.sql');
        $this->import(self::INSTALLED_2026 . 'migration-history.sql');
        $this->connection->insert('`' . $this->prefix . 'account`', [
            'id' => 1,
            'username' => 'installed_user',
            'mail' => 'installed@example.invalid',
        ]);
    }

    private function insertSport(string $name, string $speed, ?int $internalSportId = null): void
    {
        $this->connection->insert('`' . $this->prefix . 'sport`', [
            'name' => $name,
            'speed' => $speed,
            'internal_sport_id' => $internalSportId,
            'accountid' => 1,
        ]);
    }

    /**
     * @return list<string>
     */
    private function characterSets(): array
    {
        return $this->connection->fetchFirstColumn(
            'SELECT DISTINCT CHARACTER_SET_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND CHARACTER_SET_NAME IS NOT NULL'
        );
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function describeSchema(): array
    {
        $parameters = [$this->prefix . '%', 'messenger_messages'];

        return [
            'tables' => $this->connection->fetchAllAssociative(
                'SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
                    FROM information_schema.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND (TABLE_NAME LIKE ? OR TABLE_NAME = ?)
                    ORDER BY TABLE_NAME',
                $parameters
            ),
            'columns' => $this->connection->fetchAllAssociative(
                'SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA, COLLATION_NAME
                    FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND (TABLE_NAME LIKE ? OR TABLE_NAME = ?)
                    ORDER BY TABLE_NAME, COLUMN_NAME',
                $parameters
            ),
            'indexes' => $this->connection->fetchAllAssociative(
                'SELECT TABLE_NAME, NON_UNIQUE, INDEX_NAME = "PRIMARY" AS IS_PRIMARY, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS COLUMN_NAMES
                    FROM information_schema.STATISTICS
                    WHERE TABLE_SCHEMA = DATABASE() AND (TABLE_NAME LIKE ? OR TABLE_NAME = ?)
                    GROUP BY TABLE_NAME, INDEX_NAME, NON_UNIQUE
                    ORDER BY TABLE_NAME, COLUMN_NAMES, NON_UNIQUE, IS_PRIMARY',
                $parameters
            ),
            'foreign keys' => $this->connection->fetchAllAssociative(
                'SELECT k.TABLE_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME, r.DELETE_RULE, r.UPDATE_RULE
                    FROM information_schema.KEY_COLUMN_USAGE k
                    INNER JOIN information_schema.REFERENTIAL_CONSTRAINTS r
                        ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND r.TABLE_NAME = k.TABLE_NAME
                    WHERE k.TABLE_SCHEMA = DATABASE() AND (k.TABLE_NAME LIKE ? OR k.TABLE_NAME = ?)
                    ORDER BY k.TABLE_NAME, k.COLUMN_NAME',
                $parameters
            ),
            'checks' => $this->connection->fetchAllAssociative(
                'SELECT TABLE_NAME, CHECK_CLAUSE
                    FROM information_schema.CHECK_CONSTRAINTS
                    WHERE CONSTRAINT_SCHEMA = DATABASE() AND (TABLE_NAME LIKE ? OR TABLE_NAME = ?)
                    ORDER BY TABLE_NAME, CHECK_CLAUSE',
                $parameters
            ),
            'triggers' => $this->connection->fetchAllAssociative(
                'SELECT TRIGGER_NAME, EVENT_OBJECT_TABLE, EVENT_MANIPULATION, ACTION_TIMING, ACTION_STATEMENT
                    FROM information_schema.TRIGGERS
                    WHERE TRIGGER_SCHEMA = DATABASE() AND (EVENT_OBJECT_TABLE LIKE ? OR EVENT_OBJECT_TABLE = ?)
                    ORDER BY TRIGGER_NAME',
                $parameters
            ),
        ];
    }
}
