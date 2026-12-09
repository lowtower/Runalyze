<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Tool\Backup;

use PDO;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Tool\Backup\BulkInserter;

#[\PHPUnit\Framework\Attributes\Group('requiresSqlite')]
final class BulkInserterTest extends TestCase
{
    public function testInsertsIntoSuppliedConnectionWithAccountAndPrefix(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec('CREATE TABLE custom_sport (id INTEGER PRIMARY KEY, name TEXT NOT NULL, accountid INTEGER NOT NULL)');

        $inserter = new BulkInserter($pdo, 'runalyze_sport', ['name'], 42, 'custom_');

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
        ], $pdo->query('SELECT id, name, accountid FROM custom_sport ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
    }

    public function testRelationTableDoesNotReceiveAccountColumn(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec('CREATE TABLE custom_activity_tag (activityid INTEGER NOT NULL, tagid INTEGER NOT NULL)');

        $inserter = new BulkInserter($pdo, 'runalyze_activity_tag', ['activityid', 'tagid'], 42, 'custom_');

        $inserter->insert([7, 9]);

        $this->assertSame([
            [
                'activityid' => 7,
                'tagid' => 9,
            ],
        ], $pdo->query('SELECT activityid, tagid FROM custom_activity_tag')->fetchAll(PDO::FETCH_ASSOC));
    }
}
