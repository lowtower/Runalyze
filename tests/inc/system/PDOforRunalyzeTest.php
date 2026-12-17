<?php

declare(strict_types=1);

#[\PHPUnit\Framework\Attributes\Group('dependsOn')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
final class PDOforRunalyzeTest extends \PHPUnit\Framework\TestCase
{
    protected PDOforRunalyze $object;

    protected function setUp(): void
    {
        \SessionAccountHandler::setAccount([
            'id' => 0,
            'username' => 'runalyze',
            'language' => 'de',
            'timezone' => '43',
            'mail' => 'noreply@runalyze.com',
        ]);

        $this->object = DB::getInstance();
        $this->object->setAccountID(0);
        $this->object->stopAddingAccountID();

        $this->object->exec('DELETE FROM `runalyze_training`');
    }

    protected function tearDown(): void
    {
        $this->object->exec('DELETE FROM `runalyze_training`');
    }

    public function testStartAddingAccountID(): void
    {
        $this->object->exec('INSERT INTO `runalyze_training` (`s`, `accountid`, `sportid`, `time`) VALUES(100, 1, 0, 1477843525)');
        $this->object->exec('INSERT INTO `runalyze_training` (`s`, `accountid`, `sportid`, `time`) VALUES(200, 1, 0, 1477843525)');
        $this->object->exec('INSERT INTO `runalyze_training` (`s`, `accountid`, `sportid`, `time`) VALUES(66, 3, 0, 1477843525)');

        $this->object->setAccountID(1);
        $this->object->startAddingAccountID();

        $this->assertEquals(300, $this->object->query('SELECT SUM(`s`) FROM `runalyze_training`')->fetchColumn());
        $this->assertEquals(2, $this->object->query('SELECT COUNT(*) FROM `runalyze_training`')->fetchColumn());

        $this->object->setAccountID(3);

        $this->assertEquals(66, $this->object->query('SELECT SUM(`s`) FROM `runalyze_training`')->fetchColumn());
        $this->assertEquals(1, $this->object->query('SELECT COUNT(*) FROM `runalyze_training`')->fetchColumn());

        $this->object->stopAddingAccountID();

        $this->assertEquals(366, $this->object->query('SELECT SUM(`s`) FROM `runalyze_training`')->fetchColumn());
        $this->assertEquals(3, $this->object->query('SELECT COUNT(*) FROM `runalyze_training`')->fetchColumn());

        $this->object->exec('DELETE FROM `runalyze_training`');
    }

    public function testDeleteByID(): void
    {
        $this->assertEquals(0, $this->object->query('SELECT COUNT(*) FROM `runalyze_training`')->fetchColumn());

        $this->object->exec('INSERT INTO `runalyze_training` (`id`, `s`, `accountid`, `sportid`, `time`) VALUES(1, 100, 0, 0, 1477843525)');
        $this->object->exec('INSERT INTO `runalyze_training` (`id`, `s`, `accountid`, `sportid`, `time`) VALUES(2, 200, 0, 0, 1477843525)');
        $this->object->exec('INSERT INTO `runalyze_training` (`id`, `s`, `accountid`, `sportid`, `time`) VALUES(3, 300, 0, 0, 1477843525)');

        $this->assertEquals(3, $this->object->query('SELECT COUNT(*) FROM `runalyze_training`')->fetchColumn());

        $this->object->deleteByID('training', 2);
        $this->assertEquals('1,3', $this->object->query('SELECT GROUP_CONCAT(`id`) FROM `runalyze_training` GROUP BY `accountid`')->fetchColumn());

        $this->assertEquals(2, $this->object->query('SELECT COUNT(*) FROM `runalyze_training`')->fetchColumn());

        $this->object->deleteByID('training', 1);
        $this->object->deleteByID('training', 3);

        $this->assertEquals(0, $this->object->query('SELECT COUNT(*) FROM `runalyze_training`')->fetchColumn());

        $this->object->exec('DELETE FROM `runalyze_training`');
    }

    public function testUpdate(): void
    {
        $this->object->insert('training', ['id', 's', 'distance', 'sportid', 'time'], [1, 600, 1, 0, 1477843525]);
        $this->object->insert('training', ['id', 's', 'distance', 'sportid', 'time'], [2, 900, 1, 0, 1477843525]);
        $this->object->insert('training', ['id', 's', 'distance', 'sportid', 'time'], [3, 300, 1, 0, 1477843525]);

        $this->object->update('training', 1, 'distance', 2);
        $this->assertEquals([600, 2], $this->object->query('SELECT `s`, `distance` FROM `runalyze_training` WHERE `id`=1 LIMIT 1')->fetch(PDO::FETCH_NUM));

        $this->object->update('training', 2, 'distance', 3);
        $this->assertEquals([900, 3], $this->object->query('SELECT `s`, `distance` FROM `runalyze_training` WHERE `id`=2 LIMIT 1')->fetch(PDO::FETCH_NUM));

        $this->object->update('training', 3, ['s', 'distance'], [150, 0.5]);
        $this->assertEquals([150, 0.5], $this->object->query('SELECT `s`, `distance` FROM `runalyze_training` WHERE `id`=3 LIMIT 1')->fetch(PDO::FETCH_NUM));

        $this->object->updateWhere('training', '`distance` > 1', 'title', 'Super weit.');
        $this->assertEquals('1,2', $this->object->query('SELECT GROUP_CONCAT(`id`) FROM `runalyze_training` WHERE `title`="Super weit." GROUP BY `accountid`')->fetchColumn());

        $this->assertSame(3, $this->object->exec('DELETE FROM `runalyze_training`'));
        $this->assertEquals(0, $this->object->query('SELECT COUNT(*) FROM `runalyze_training`')->fetchColumn());

        $this->object->exec('DELETE FROM `runalyze_training`');
    }

    public function testPrepare(): void
    {
        $Insert = $this->object->prepare('INSERT INTO `runalyze_training` (`id`, `s`, `distance`, `accountid`, `sportid`, `time`) VALUES (:id, :s, :distance, :accountid, :sportid, :ttime)');
        $Insert->bindValue('id', 1);
        $Insert->bindValue('s', 300);
        $Insert->bindValue('distance', 1);
        $Insert->bindValue('sportid', 0);
        $Insert->bindValue('accountid', 0);
        $Insert->bindValue('ttime', 1477843525);
        $Insert->execute();

        $Insert->bindValue('id', 2);
        $Insert->bindValue('s', 610);
        $Insert->bindValue('distance', 2.1);
        $Insert->bindValue('sportid', 0);
        $Insert->bindValue('accountid', 0);
        $Insert->bindValue('ttime', 1477843525);
        $Insert->execute();

        $Insert->bindValue('id', 3);
        $Insert->bindValue('s', 3111);
        $Insert->bindValue('distance', 11.23);
        $Insert->bindValue('sportid', 0);
        $Insert->bindValue('accountid', 0);
        $Insert->bindValue('ttime', 1477843525);
        $Insert->execute();

        $id = 0;
        $RequestDistance = $this->object->prepare('SELECT `distance` FROM `runalyze_training` WHERE `id`=:id');
        $RequestDistance->bindParam('id', $id);

        $id = 1;
        $RequestDistance->bindValue('id', $id);
        $RequestDistance->execute();
        $this->assertEquals(1, $RequestDistance->fetchColumn());
        $id = 2;
        $RequestDistance->bindValue('id', $id);
        $RequestDistance->execute();
        $this->assertEqualsWithDelta(2.1, $RequestDistance->fetchColumn(), PHP_FLOAT_EPSILON);
        $id = 3;
        $RequestDistance->bindValue('id', $id);
        $RequestDistance->execute();
        $this->assertEqualsWithDelta(11.23, $RequestDistance->fetchColumn(), PHP_FLOAT_EPSILON);

        $this->object->exec('DELETE FROM `runalyze_training`');
    }

    public function testPreparedQueriesRestrictExistingWhereClausesAndOrderingToTheSelectedAccount(): void
    {
        $this->object->exec('INSERT INTO `runalyze_training` (`id`, `s`, `accountid`, `sportid`, `time`) VALUES(1, 100, 0, 0, 1477843525), (2, 200, 1, 0, 1477843525), (3, 300, 1, 0, 1477843525)');
        $this->object->setAccountID(1);
        $this->object->startAddingAccountID();

        try {
            $statement = $this->object->prepare('SELECT `s` FROM `runalyze_training` WHERE `s` > :minimum ORDER BY `s`');
            $statement->bindValue('minimum', 0, PDO::PARAM_INT);
            $statement->execute();

            $this->assertSame([200, 300], array_map(intval(...), $statement->fetchAll(PDO::FETCH_COLUMN)));

            $ordered = $this->object->prepare('SELECT `s` FROM `runalyze_training` ORDER BY `s` DESC LIMIT 1');
            $ordered->execute();

            $this->assertSame(300, (int) $ordered->fetchColumn());

            $this->object->setAccountID(0);
            $statement = $this->object->prepare('SELECT `s` FROM `runalyze_training` WHERE `s` > :minimum ORDER BY `s`');
            $statement->bindValue('minimum', 0, PDO::PARAM_INT);
            $statement->execute();

            $this->assertSame([100], array_map(intval(...), $statement->fetchAll(PDO::FETCH_COLUMN)));
        } finally {
            $this->object->setAccountID(0);
            $this->object->stopAddingAccountID();
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('insertAccountScopeCases')]
    public function testInsertPreservesAccountScope(bool $scopeEnabled, string $outcome): void
    {
        $this->object->exec('INSERT INTO `runalyze_training` (`id`, `s`, `accountid`, `sportid`, `time`) VALUES(1, 100, 0, 0, 1477843525), (2, 200, 1, 0, 1477843525)');
        $previousErrorMode = $this->object->getAttribute(PDO::ATTR_ERRMODE);

        if ($scopeEnabled) {
            $this->object->startAddingAccountID();
        }

        try {
            if ($outcome === 'false') {
                $this->object->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
            } else {
                $this->object->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            }

            try {
                $result = $this->object->insert('training', ['id', 's', 'sportid', 'time'], [$outcome === 'success' ? 3 : 1, 300, 0, 1477843525]);
                if ($outcome === 'success') {
                    $this->assertIsInt($result);
                } else {
                    $this->assertFalse($result);
                    $this->assertSame('false', $outcome);
                }
            } catch (PDOException $exception) {
                $this->assertSame('exception', $outcome);
                $this->assertSame('23000', (string) $exception->getCode());
            }

            $expectedCount = ($scopeEnabled ? 1 : 2) + ($outcome === 'success' ? 1 : 0);
            $this->assertSame($expectedCount, (int) $this->object->query('SELECT COUNT(*) FROM `runalyze_training`')->fetchColumn());
        } finally {
            $this->object->setAttribute(PDO::ATTR_ERRMODE, $previousErrorMode);
            $this->object->stopAddingAccountID();
        }
    }

    /**
     * @return iterable<string, array{bool, string}>
     */
    public static function insertAccountScopeCases(): iterable
    {
        foreach ([true, false] as $enabled) {
            foreach (['success', 'false', 'exception'] as $outcome) {
                yield ($enabled ? 'enabled' : 'disabled') . ' ' . $outcome => [$enabled, $outcome];
            }
        }
    }

    public function testEscape(): void
    {
        $this->assertEquals('NULL', $this->object->escape(null));
        $this->assertEquals(1, $this->object->escape(true));
        $this->assertEquals(0, $this->object->escape(false));

        $this->assertEquals([0.123, '\'5\\" OR 1=1\''], $this->object->escape([0.123, '5" OR 1=1']));
    }
}
