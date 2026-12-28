<?php

declare(strict_types=1);

namespace App\Tests\Component\Tool\DatabaseCleanup;

use App\Component\Configuration\Category\ActivityView;
use App\Component\Configuration\Parameter\ElevationMethod;
use App\Component\Tool\DatabaseCleanup\ElevationsRecalculator;
use App\Tests\Fake\FakeTranslator;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\TableNotFoundException;

#[\PHPUnit\Framework\Attributes\Group('requiresSqlite')]
final class ElevationsRecalculatorTest extends \PHPUnit\Framework\TestCase
{
    private Connection $connection;

    private ActivityView $activityView;

    protected int $AccountId = 1;

    protected function setUp(): void
    {
        $this->activityView = new ActivityView(new FakeTranslator());

        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        $this->connection->executeStatement('CREATE TABLE IF NOT EXISTS `runalyze_route` (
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
        $this->connection->close();
    }

    public function testSimpleRecalculations(): void
    {
        $this->connection->executeStatement('INSERT INTO `runalyze_route` VALUES(' . $this->AccountId . ', 1,   0,   0,  0, "100|200|150", "")');
        $this->connection->executeStatement('INSERT INTO `runalyze_route` VALUES(' . $this->AccountId . ', 2, 100, 100, 50, "100|200|150", "")');
        $this->connection->executeStatement('INSERT INTO `runalyze_route` VALUES(' . $this->AccountId . ', 3,   0,   0,  0, "", "150|200|100")');
        $this->connection->executeStatement('INSERT INTO `runalyze_route` VALUES(' . $this->AccountId . ', 4, 100,   0,  0, "", "")');

        $Job = new ElevationsRecalculator($this->connection, $this->AccountId, 'runalyze_', $this->activityView);
        $Job->run();

        $sql = 'SELECT `elevation`, `elevation_up`, `elevation_down` FROM `runalyze_route` WHERE `id`=:id';

        $this->assertSame(2, $Job->numberOfRoutes());

        $this->assertEquals([100, 100, 50], $this->connection->fetchNumeric($sql, [
            'id' => 1,
        ]));

        $this->assertEquals([100, 100, 50], $this->connection->fetchNumeric($sql, [
            'id' => 2,
        ]));

        $this->assertEquals([100,  50, 100], $this->connection->fetchNumeric($sql, [
            'id' => 3,
        ]));

        $this->assertEquals([100,   0,   0], $this->connection->fetchNumeric($sql, [
            'id' => 4,
        ]));

        $this->assertEquals([
            1 => [100, 100, 50],
            2 => [100, 100, 50],
            3 => [100, 50, 100],
        ], $Job->results());
    }

    public function testRecalculationOnlyUpdatesRoutesForTheRequestedAccount(): void
    {
        $this->connection->executeStatement('INSERT INTO `runalyze_route` VALUES(1, 1, 0, 0, 0, "100|200|150", "")');
        $this->connection->executeStatement('INSERT INTO `runalyze_route` VALUES(2, 2, 0, 0, 0, "100|300|150", "")');

        $job = new ElevationsRecalculator($this->connection, $this->AccountId, 'runalyze_', $this->activityView);
        $job->run();

        $this->assertSame(1, $job->numberOfRoutes());
        $this->assertSame([
            1 => [100, 100, 50],
        ], $job->results());
        $this->assertEquals(100, $this->connection->executeQuery('SELECT `elevation` FROM `runalyze_route` WHERE `id`=1')->fetchOne());
        $this->assertEquals(0, $this->connection->executeQuery('SELECT `elevation` FROM `runalyze_route` WHERE `id`=2')->fetchOne());
    }

    public function testRecalculationRepairsIncorrectDescentWhenTotalAndAscentAreAlreadyCorrect(): void
    {
        $this->connection->executeStatement('INSERT INTO runalyze_route VALUES (1, 1, 100, 100, 0, ?, ?)', ['100|200|150', '']);
        $this->connection->executeStatement('INSERT INTO runalyze_route VALUES (1, 2, 100, 100, 50, ?, ?)', ['100|200|150', '']);

        $job = new ElevationsRecalculator($this->connection, $this->AccountId, 'runalyze_', $this->activityView);
        $job->run();

        $this->assertSame(1, $job->numberOfRoutes());
        $this->assertEquals([100, 100, 50], $this->connection->fetchNumeric('SELECT elevation, elevation_up, elevation_down FROM runalyze_route WHERE id = 1'));
        $this->assertEquals([100, 100, 50], $this->connection->fetchNumeric('SELECT elevation, elevation_up, elevation_down FROM runalyze_route WHERE id = 2'));
        $this->assertSame([
            1 => [100, 100, 50],
            2 => [100, 100, 50],
        ], $job->results());
    }

    public function testUsesConfiguredTablePrefix(): void
    {
        $this->connection->executeStatement('ALTER TABLE runalyze_route RENAME TO custom_route');
        $this->connection->executeStatement('INSERT INTO custom_route VALUES (1, 1, 0, 0, 0, ?, ?)', ['100|200|150', '']);

        $job = new ElevationsRecalculator($this->connection, $this->AccountId, 'custom_', $this->activityView);
        $job->run();

        $this->assertSame(1, $job->numberOfRoutes());
        $this->assertSame([
            1 => [100, 100, 50],
        ], $job->results());
        $this->assertEquals([100, 100, 50], $this->connection->fetchNumeric('SELECT elevation, elevation_up, elevation_down FROM custom_route WHERE id = 1'));
    }

    public function testMissingRouteTablePropagatesDatabaseException(): void
    {
        $job = new ElevationsRecalculator($this->connection, $this->AccountId, 'missing_', $this->activityView);

        $this->expectException(TableNotFoundException::class);
        $job->run();
    }

    public function testExplicitSmoothingMethodAndThresholdAreApplied(): void
    {
        $this->connection->executeStatement('INSERT INTO runalyze_route VALUES (1, 1, 0, 0, 0, ?, ?)', ['100|105|100', '']);

        $configuration = new ActivityView(new FakeTranslator(), [
            'ELEVATION_METHOD' => ElevationMethod::THRESHOLD,
            'ELEVATION_TRESHOLD' => '10',
        ]);

        $job = new ElevationsRecalculator($this->connection, $this->AccountId, 'runalyze_', $configuration);
        $job->run();

        $this->assertSame([
            1 => [0, 0, 0],
        ], $job->results());

        $configuration->set('ELEVATION_TRESHOLD', '3');

        $job = new ElevationsRecalculator($this->connection, $this->AccountId, 'runalyze_', $configuration);
        $job->run();

        $this->assertSame([
            1 => [5, 5, 5],
        ], $job->results());

        $configuration->set('ELEVATION_TRESHOLD', '10');
        $configuration->set('ELEVATION_METHOD', ElevationMethod::NONE);

        $job = new ElevationsRecalculator($this->connection, $this->AccountId, 'runalyze_', $configuration);
        $job->run();

        $this->assertSame([
            1 => [5, 5, 5],
        ], $job->results());
        $this->assertEquals([5, 5, 5], $this->connection->fetchNumeric('SELECT elevation, elevation_up, elevation_down FROM runalyze_route WHERE id = 1'));
    }

    public function testCorrectedElevationsTakePrecedenceOverOriginalElevations(): void
    {
        $this->connection->executeStatement('INSERT INTO `runalyze_route` VALUES(1, 1, 0, 0, 0, "100|300|150", "100|200|150")');

        $job = new ElevationsRecalculator($this->connection, $this->AccountId, 'runalyze_', $this->activityView);
        $job->run();

        $this->assertSame([
            1 => [100, 100, 50],
        ], $job->results());
    }

    public function testUnknownElevationsAreSkipped(): void
    {
        $this->connection->executeStatement('INSERT INTO `runalyze_route` VALUES(1, 1, 65535, 65535, 65535, "100||200||150|", "")');

        $job = new ElevationsRecalculator($this->connection, $this->AccountId, 'runalyze_', $this->activityView);
        $job->run();

        $this->assertSame([
            1 => [100, 100, 50],
        ], $job->results());
    }

    public function testAllBatchesAreRecalculated(): void
    {
        $numberOfRoutes = ElevationsRecalculator::BATCH_SIZE + 1;

        for ($id = 1; $id <= $numberOfRoutes; ++$id) {
            $this->connection->executeStatement('INSERT INTO runalyze_route VALUES (1, ?, 0, 0, 0, ?, ?)', [$id, '100|200|150', '']);
        }

        $job = new ElevationsRecalculator($this->connection, $this->AccountId, 'runalyze_', $this->activityView);
        $job->run();

        $this->assertSame($numberOfRoutes, $job->numberOfRoutes());
        $this->assertSame(array_fill(1, $numberOfRoutes, [100, 100, 50]), $job->results());
        $this->assertEquals($numberOfRoutes, $this->connection->fetchOne('SELECT COUNT(*) FROM runalyze_route WHERE elevation = 100'));
    }
}
