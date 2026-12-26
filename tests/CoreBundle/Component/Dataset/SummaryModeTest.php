<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Dataset;

use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Dataset\SummaryMode;

#[Group('requiresSqlite')]
final class SummaryModeTest extends TestCase
{
    private PDO $PDO;

    protected function setUp(): void
    {
        $this->PDO = new PDO('sqlite::memory:');
        $this->PDO->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->PDO->exec('CREATE TABLE IF NOT EXISTS `testtable` (`value` float, `s` float);');
    }

    protected function tearDown(): void
    {
        $this->PDO->exec('DROP TABLE `testtable`');
    }

    private function query(string $statement): PDOStatement
    {
        $result = $this->PDO->query($statement);
        $this->assertInstanceOf(PDOStatement::class, $result);

        return $result;
    }

    protected function fetchResult(SummaryMode $mode): mixed
    {
        return $this->query('SELECT ' . $mode->query('value') . ' FROM `testtable`')->fetchColumn();
    }

    /**
     * @param array<int, int[]> $dataArrays
     */
    protected function insertData(array $dataArrays): void
    {
        foreach ($dataArrays as $data) {
            $this->PDO->exec('INSERT INTO `testtable` VALUES (' . $data[0] . ', ' . $data[1] . ')');
        }
    }

    public function testAvg(): void
    {
        $this->insertData([[1, 1], [2, 1], [3, 1]]);

        $this->assertEquals(2, $this->fetchResult(SummaryMode::Average));
    }

    public function testAvgBasedOnDuration(): void
    {
        $this->insertData([[10, 7], [20, 2], [30, 1], [513, 0]]);

        $this->assertEquals(14, $this->fetchResult(SummaryMode::Average));
    }

    public function testSum(): void
    {
        $this->insertData([[1, 1], [2, 1], [3, 1]]);

        $this->assertEquals(6, $this->fetchResult(SummaryMode::Sum));
    }

    public function testMax(): void
    {
        $this->insertData([[10, 7], [20, 2], [30, 1], [513, 0]]);

        $this->assertEquals(513, $this->fetchResult(SummaryMode::Maximum));
    }

    public function testDurationWeightedAverageIncludesZeroValuesWhenRequested(): void
    {
        $this->insertData([[10, 1], [0, 3]]);

        $this->assertEquals(10, $this->fetchResult(SummaryMode::Average));
        $this->assertEqualsWithDelta(2.5, $this->fetchResult(SummaryMode::AverageWithZero), PHP_FLOAT_EPSILON);
    }

    public function testVO2maxSummaryUsesExplicitElevationCorrection(): void
    {
        $this->PDO->exec('ALTER TABLE testtable ADD COLUMN vo2max float');
        $this->PDO->exec('ALTER TABLE testtable ADD COLUMN vo2max_with_elevation float');
        $this->PDO->exec('ALTER TABLE testtable ADD COLUMN use_vo2max integer');
        $this->PDO->exec('INSERT INTO testtable (s, vo2max, vo2max_with_elevation, use_vo2max) VALUES (1, 40, 48, 1), (3, 60, 0, 1), (5, 90, 100, 0), (5, 0, 100, 1)');

        $uncorrected = $this->query('SELECT ' . SummaryMode::VO2max->query('value', false) . ' FROM testtable')->fetchColumn();
        $corrected = $this->query('SELECT ' . SummaryMode::VO2max->query('value', true) . ' FROM testtable')->fetchColumn();
        $default = $this->query('SELECT ' . SummaryMode::VO2max->query('value') . ' FROM testtable')->fetchColumn();

        $this->assertEquals(55, $uncorrected);
        $this->assertEquals(57, $corrected);
        $this->assertSame($uncorrected, $default);
    }
}
