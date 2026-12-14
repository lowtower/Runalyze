<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Tool\Backup;

use Doctrine\DBAL\DriverManager;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\BulkInserter;

#[\PHPUnit\Framework\Attributes\Group('requiresSqlite')]
final class BulkInserterTest extends TestCase
{
    public function testInsertsIntoSuppliedConnectionWithAccountAndPrefix(): void
    {
        $connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        $connection->executeStatement('CREATE TABLE custom_sport (id INTEGER PRIMARY KEY, name TEXT NOT NULL, accountid INTEGER NOT NULL)');

        $inserter = new BulkInserter($connection, 'runalyze_sport', ['name'], 42, 'custom_');

        $this->assertSame(1, $inserter->insert(['Running']));
        $this->assertSame(2, $inserter->insert(['Swimming']));

        $this->assertSame([
            [
                'id' => 1,
                'name' => 'Running',
                'accountid' => 42,
            ],
            [
                'id' => 2,
                'name' => 'Swimming',
                'accountid' => 42,
            ],
        ], $connection->executeQuery('SELECT id, name, accountid FROM custom_sport ORDER BY id')->fetchAllAssociative());
    }

    public function testNullableDataWithoutGeneratedIdUsesAccountId(): void
    {
        $connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        $connection->executeStatement('CREATE TABLE custom_hrv (activityid INTEGER PRIMARY KEY, data TEXT, accountid INTEGER NOT NULL)');

        $inserter = new BulkInserter($connection, 'runalyze_hrv', ['activityid', 'data'], 42, 'custom_');

        $this->assertSame(0, $inserter->insert([7, null]));
        $this->assertSame(0, $inserter->insert([8, 'data']));
        $this->assertSame([
            [
                'activityid' => 7,
                'data' => null,
                'accountid' => 42,
            ],
            [
                'activityid' => 8,
                'data' => 'data',
                'accountid' => 42,
            ],
        ], $connection->fetchAllAssociative('SELECT * FROM custom_hrv ORDER BY activityid'));
    }

    public function testRejectsIncompleteRowAfterSuccessfulInsert(): void
    {
        $connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        $connection->executeStatement('CREATE TABLE custom_sport (id INTEGER PRIMARY KEY, name TEXT NOT NULL, accountid INTEGER NOT NULL)');

        $inserter = new BulkInserter($connection, 'runalyze_sport', ['name'], 42, 'custom_');
        $inserter->insert(['Running']);

        $this->expectException(InvalidArgumentException::class);
        $inserter->insert([]);
    }

    public function testRelationTableDoesNotReceiveAccountColumn(): void
    {
        $connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        $connection->executeStatement('CREATE TABLE custom_activity_tag (activityid INTEGER NOT NULL, tagid INTEGER NOT NULL)');

        $inserter = new BulkInserter($connection, 'runalyze_activity_tag', ['activityid', 'tagid'], 42, 'custom_');

        $this->assertSame(0, $inserter->insert([7, 9]));

        $this->assertSame([
            [
                'activityid' => 7,
                'tagid' => 9,
            ],
        ], $connection->executeQuery('SELECT activityid, tagid FROM custom_activity_tag')->fetchAllAssociative());
    }
}
