<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Tool\DatabaseCleanup;

use Runalyze\Bundle\CoreBundle\Component\Tool\DatabaseCleanup\ElevationsRecalculator;
use Runalyze\Tests\Fake\FakeTranslator;

#[\PHPUnit\Framework\Attributes\Group('requiresSqlite')]
final class ElevationsRecalculatorTest extends \PHPUnit\Framework\TestCase
{
    protected \PDO $PDO;

    protected int $AccountId = 1;

    protected function setUp(): void
    {
        $this->PDO = new \PDO('sqlite::memory:');
        $this->PDO->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->PDO->exec('CREATE TABLE IF NOT EXISTS `runalyze_route` (
            `accountid` int,
            `id` int,
            `elevation` smallint,
            `elevation_up` smallint,
            `elevation_down` smallint,
            `elevations_original` text,
            `elevations_corrected` text
            );
        ');
    }

    protected function tearDown(): void
    {
        $this->PDO->exec('DROP TABLE `runalyze_route`');
    }

    public function testSimpleRecalculations(): void
    {
        $this->PDO->exec('INSERT INTO `runalyze_route` VALUES(' . $this->AccountId . ', 1,   0,   0,  0, "100|200|150", "")');
        $this->PDO->exec('INSERT INTO `runalyze_route` VALUES(' . $this->AccountId . ', 2, 100, 100, 50, "100|200|150", "")');
        $this->PDO->exec('INSERT INTO `runalyze_route` VALUES(' . $this->AccountId . ', 3,   0,   0,  0, "", "150|200|100")');
        $this->PDO->exec('INSERT INTO `runalyze_route` VALUES(' . $this->AccountId . ', 4, 100,   0,  0, "", "")');

        $Job = new ElevationsRecalculator($this->PDO, $this->AccountId, 'runalyze_', new FakeTranslator());
        $Job->run();

        $Fetch = $this->PDO->prepare('SELECT `elevation`, `elevation_up`, `elevation_down` FROM `runalyze_route` WHERE `id`=:id');
        $Fetch->setFetchMode(\PDO::FETCH_NUM);

        $this->assertSame(2, $Job->numberOfRoutes());

        $Fetch->execute([
            ':id' => 1,
        ]);
        $this->assertEquals([100, 100, 50], $Fetch->fetch());

        $Fetch->execute([
            ':id' => 2,
        ]);
        $this->assertEquals([100, 100, 50], $Fetch->fetch());

        $Fetch->execute([
            ':id' => 3,
        ]);
        $this->assertEquals([100,  50, 100], $Fetch->fetch());

        $Fetch->execute([
            ':id' => 4,
        ]);
        $this->assertEquals([100,   0,   0], $Fetch->fetch());

        $this->assertEquals([
            1 => [100, 100, 50],
            2 => [100, 100, 50],
            3 => [100, 50, 100],
        ], $Job->results());
    }

    public function testRecalculationOnlyUpdatesRoutesForTheRequestedAccount(): void
    {
        $this->PDO->exec('INSERT INTO `runalyze_route` VALUES(1, 1, 0, 0, 0, "100|200|150", "")');
        $this->PDO->exec('INSERT INTO `runalyze_route` VALUES(2, 2, 0, 0, 0, "100|300|150", "")');

        $job = new ElevationsRecalculator($this->PDO, $this->AccountId, 'runalyze_', new FakeTranslator());
        $job->run();

        $this->assertSame(1, $job->numberOfRoutes());
        $this->assertSame([
            1 => [100, 100, 50],
        ], $job->results());
        $this->assertEquals(100, $this->PDO->query('SELECT `elevation` FROM `runalyze_route` WHERE `id`=1')->fetchColumn());
        $this->assertEquals(0, $this->PDO->query('SELECT `elevation` FROM `runalyze_route` WHERE `id`=2')->fetchColumn());
    }

    public function testCorrectedElevationsTakePrecedenceOverOriginalElevations(): void
    {
        $this->PDO->exec('INSERT INTO `runalyze_route` VALUES(1, 1, 0, 0, 0, "100|300|150", "100|200|150")');

        $job = new ElevationsRecalculator($this->PDO, $this->AccountId, 'runalyze_', new FakeTranslator());
        $job->run();

        $this->assertSame([
            1 => [100, 100, 50],
        ], $job->results());
    }
}
