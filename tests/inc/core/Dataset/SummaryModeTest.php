<?php

declare(strict_types=1);

namespace Runalyze\Dataset;

use PDO;
use PDOStatement;

#[\PHPUnit\Framework\Attributes\Group('requiresSqlite')]
final class SummaryModeTest extends \PHPUnit\Framework\TestCase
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

    protected function fetchResult(int $mode): mixed
    {
        return $this->query('SELECT ' . SummaryMode::query($mode, 'value') . ' FROM `testtable`')->fetchColumn();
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

    public function testNoSummary(): void
    {
        $this->assertSame('', SummaryMode::query(SummaryMode::NO, 'value'));
    }

    public function testAvg(): void
    {
        $this->insertData([[1, 1], [2, 1], [3, 1]]);

        $this->assertEquals(2, $this->fetchResult(SummaryMode::AVG));
    }

    public function testAvgBasedOnDuration(): void
    {
        $this->insertData([[10, 7], [20, 2], [30, 1], [513, 0]]);

        $this->assertEquals(14, $this->fetchResult(SummaryMode::AVG));
    }

    public function testSum(): void
    {
        $this->insertData([[1, 1], [2, 1], [3, 1]]);

        $this->assertEquals(6, $this->fetchResult(SummaryMode::SUM));
    }

    public function testMax(): void
    {
        $this->insertData([[10, 7], [20, 2], [30, 1], [513, 0]]);

        $this->assertEquals(513, $this->fetchResult(SummaryMode::MAX));
    }

    public function testMin(): void
    {
        $this->insertData([[10, 7], [20, 2], [30, 1], [513, 0]]);

        $this->assertEquals(10, $this->fetchResult(SummaryMode::MIN));
    }

    public function testAvgWithoutNull(): void
    {
        $this->insertData([[5, 1], [0, 1]]);

        $this->assertEquals(5, $this->fetchResult(SummaryMode::AVG));
        $this->assertEquals(5, $this->fetchResult(SummaryMode::AVG_WITHOUT_NULL));
    }

    public function testDurationWeightedAverageIncludesZeroValuesWhenRequested(): void
    {
        $this->insertData([[10, 1], [0, 3]]);

        $this->assertEquals(10, $this->fetchResult(SummaryMode::AVG));
        $this->assertEqualsWithDelta(2.5, $this->fetchResult(SummaryMode::AVG_WITH_ZERO), PHP_FLOAT_EPSILON);
    }

    public function testVO2maxSummaryUsesExplicitElevationCorrection(): void
    {
        $this->PDO->exec('ALTER TABLE testtable ADD COLUMN vo2max float');
        $this->PDO->exec('ALTER TABLE testtable ADD COLUMN vo2max_with_elevation float');
        $this->PDO->exec('ALTER TABLE testtable ADD COLUMN use_vo2max integer');
        $this->PDO->exec('INSERT INTO testtable (s, vo2max, vo2max_with_elevation, use_vo2max) VALUES (1, 40, 48, 1), (3, 60, 0, 1), (5, 90, 100, 0), (5, 0, 100, 1)');

        $uncorrected = $this->query('SELECT ' . SummaryMode::query(SummaryMode::VO2MAX, 'value', false) . ' FROM testtable')->fetchColumn();
        $corrected = $this->query('SELECT ' . SummaryMode::query(SummaryMode::VO2MAX, 'value', true) . ' FROM testtable')->fetchColumn();
        $default = $this->query('SELECT ' . SummaryMode::query(SummaryMode::VO2MAX, 'value') . ' FROM testtable')->fetchColumn();

        $this->assertEquals(55, $uncorrected);
        $this->assertEquals(57, $corrected);
        $this->assertSame($uncorrected, $default);
    }

    public function testDurationWeightedAverageOfMultipleColumns(): void
    {
        $this->PDO->exec('ALTER TABLE testtable ADD COLUMN other_value float');
        $this->PDO->exec('INSERT INTO testtable (value, s, other_value) VALUES (10, 1, 0), (0, 3, 20)');

        $withoutZero = $this->query('SELECT ' . SummaryMode::queryForAvg(['value', 'other_value']) . ' FROM testtable')->fetch(PDO::FETCH_ASSOC);
        $withZero = $this->query('SELECT ' . SummaryMode::queryForAvgWithZero(['value', 'other_value']) . ' FROM testtable')->fetch(PDO::FETCH_ASSOC);

        $this->assertEquals([
            'value' => 10,
            'other_value' => 20,
        ], $withoutZero);
        $this->assertEquals([
            'value' => 2.5,
            'other_value' => 15,
        ], $withZero);
    }
}
