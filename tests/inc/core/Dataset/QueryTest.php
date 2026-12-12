<?php

declare(strict_types=1);

namespace Runalyze\Dataset;

use DB;
use PHPUnit\Framework\TestCase;

#[\PHPUnit\Framework\Attributes\Group('dependsOn')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
final class QueryTest extends TestCase
{
    protected \PDO $PDO;

    protected Query $Query;

    protected int $Running;

    protected function setUp(): void
    {
        $this->PDO = DB::getInstance();
        $this->PDO->beginTransaction();

        $this->Query = new Query(new DefaultConfiguration(new \Runalyze\Tests\Fake\FakeTranslator()), $this->PDO, 1, new \Runalyze\Tests\Fake\FakeTranslator());
        $this->Running = \Runalyze\Configuration::General()->runningSport();
    }

    protected function tearDown(): void
    {
        $this->PDO->rollBack();
    }

    /**
     * @param array<string, int>|array<string, string>|array<string, bool> $data
     */
    protected function insertActivity(array $data): void
    {
        $data['accountid'] ??= 1;

        $data['sportid'] ??= $this->Running;

        $data['is_public'] ??= 1;

        $this->PDO->query('INSERT INTO `runalyze_training` (`' . implode('`, `', array_keys($data)) . '`) VALUES ("' . implode('", "', $data) . '")');
    }

    public function testThatMethodsWorkForDefaultConfiguration(): void
    {
        $this->insertActivity([
            'time' => time() - DAY_IN_S,
            's' => 100,
        ]);

        $this->assertIsArray($this->Query->statementToFetchActivities(0, time())->fetchAll());
        $this->assertIsArray($this->Query->statementToFetchActivitySports(0, time(), $this->Running)->fetchAll());
        $this->assertIsArray($this->Query->fetchSummaryForSport($this->Running));
        $this->assertIsArray($this->Query->fetchSummaryForTimerange($this->Running));

        $this->Query->showOnlyPublicActivities();
        $this->assertIsArray($this->Query->fetchSummaryForSport($this->Running, time() - 366 * DAY_IN_S, time()));
        $this->assertIsArray($this->Query->fetchSummaryForTimerange($this->Running, 31 * DAY_IN_S));
        $this->assertIsArray($this->Query->fetchSummaryForTimerange($this->Running, 366 * DAY_IN_S, time() - 2 * DAY_IN_S, time() + 366 * DAY_IN_S));
    }

    public function testThatSelectQueriesAreValid(): void
    {
        $this->assertNotNull($this->PDO->query('SELECT ' . $this->Query->queryToSelectAllKeys() . ' FROM `runalyze_training` AS `t` LIMIT 1')->fetch());
        $this->assertNotNull($this->PDO->query('SELECT ' . $this->Query->queryToSelectActiveKeys() . ' FROM `runalyze_training` AS `t` LIMIT 1')->fetch());
    }

    public function testTimerangeAndPrivacyForSingleActivities(): void
    {
        $this->insertActivity([
            'time' => time() - DAY_IN_S,
            'is_public' => '0',
            's' => 600,
        ]);
        $this->insertActivity([
            'time' => time() - DAY_IN_S,
            'is_public' => '1',
            's' => 300,
        ]);
        $this->insertActivity([
            'time' => time() + DAY_IN_S,
            'is_public' => '1',
            's' => 100,
        ]);

        $this->Query->showOnlyPublicActivities();
        $allActivities = $this->Query->statementToFetchActivities(0, time())
            ->fetchAll();

        $this->assertCount(1, $allActivities);
        $this->assertEquals(300, $allActivities[0]['s']);
    }

    public function testDurationSumWithDistance(): void
    {
        $this->insertActivity([
            'time' => time() - DAY_IN_S,
            's' => 900,
            'distance' => 0,
        ]);
        $this->insertActivity([
            'time' => time() - DAY_IN_S,
            's' => 600,
            'distance' => 2,
        ]);

        $Context = new Context($this->Query->fetchSummaryForSport($this->Running), 1);

        $this->assertEquals(600, $Context->data(Keys\Pace::DURATION_SUM_WITH_DISTANCE_KEY));
    }

    public function testSummary(): void
    {
        $this->insertActivity([
            'time' => time() - DAY_IN_S,
            's' => 100,
            'sportid' => 1,
        ]);
        $this->insertActivity([
            'time' => time() - 5 * DAY_IN_S,
            's' => 200,
            'sportid' => 2,
        ]);
        $this->insertActivity([
            'time' => time() - 5 * DAY_IN_S,
            's' => 123,
            'sportid' => 2,
        ]);
        $this->insertActivity([
            'time' => time() - 9 * DAY_IN_S,
            's' => 500,
            'sportid' => 3,
        ]);

        $summary = [
            $this->Query->fetchSummaryForSport(1),
            $this->Query->fetchSummaryForSport(2),
            $this->Query->fetchSummaryForSport(3),
        ];

        foreach ($summary as $row) {
            $this->assertIsArray($row);
        }

        $this->assertSame(['1', '2', '1'], array_map(fn (array $data) => $data['num'], $summary));
        $this->assertSame(['100.00', '323.00', '500.00'], array_map(fn (array $data) => $data['s'], $summary));
    }

    public function testSummaryForWeekTimerange(): void
    {
        $this->insertActivity([
            'time' => time() - DAY_IN_S,
            's' => 100,
        ]);
        $this->insertActivity([
            'time' => time() - 5 * DAY_IN_S,
            's' => 200,
        ]);
        $this->insertActivity([
            'time' => time() - 5 * DAY_IN_S,
            's' => 123,
            'sportid' => $this->Running + 1,
        ]);
        $this->insertActivity([
            'time' => time() - 9 * DAY_IN_S,
            's' => 500,
        ]);

        $summary = $this->Query->fetchSummaryForTimerange($this->Running);

        $this->assertCount(2, $summary);
        $this->assertEquals(300, $summary[0]['s']);
        $this->assertEquals(500, $summary[1]['s']);
    }

    public function testSummaryForMonthTimerange(): void
    {
        $this->insertActivity([
            'time' => mktime(12, 0, 0, 6, 15, 2015),
            's' => 100,
        ]);
        $this->insertActivity([
            'time' => mktime(12, 0, 0, 6, 1, 2015),
            's' => 200,
        ]);
        $this->insertActivity([
            'time' => mktime(12, 0, 0, 6, 12, 2015),
            's' => 123,
            'sportid' => $this->Running + 1,
        ]);
        $this->insertActivity([
            'time' => mktime(12, 0, 0, 5, 31, 2015),
            's' => 500,
        ]);

        $summary = $this->Query->fetchSummaryForTimerange($this->Running, Query::MONTH_TIMERANGE);

        $this->assertCount(2, $summary);
        $this->assertEquals(300, $summary[0]['s']);
        $this->assertEquals(500, $summary[1]['s']);
    }

    public function testSummaryForYearTimerange(): void
    {
        $this->insertActivity([
            'time' => mktime(12, 0, 0, 6, 15, 2015),
            's' => 100,
        ]);
        $this->insertActivity([
            'time' => mktime(12, 0, 0, 1, 1, 2015),
            's' => 200,
        ]);
        $this->insertActivity([
            'time' => mktime(12, 0, 0, 12, 31, 2014),
            's' => 123,
            'sportid' => $this->Running + 1,
        ]);
        $this->insertActivity([
            'time' => mktime(12, 0, 0, 12, 31, 2014),
            's' => 500,
        ]);

        $summary = $this->Query->fetchSummaryForTimerange($this->Running, Query::YEAR_TIMERANGE);

        $this->assertCount(2, $summary);
        $this->assertEquals(300, $summary[0]['s']);
        $this->assertEquals(500, $summary[1]['s']);
    }
}
