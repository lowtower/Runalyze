<?php

declare(strict_types=1);

namespace Runalyze\Parameter\Application;

#[\PHPUnit\Framework\Attributes\Group('dependsOn')]
#[\PHPUnit\Framework\Attributes\Group('dependsOnOldDatabase')]
final class WeekStartTest extends \PHPUnit\Framework\TestCase
{
    protected WeekStart $Object;

    protected \PDO $PDO;

    /**
     * @var array<string, array{int, int}> Date mapped to Monday-start and Sunday-start week numbers.
     */
    protected array $TestDates = [
        '3 January 2015' => [1, 1],
        '4 January 2015' => [1, 2],
        '26 October 2015' => [44, 44],
        '1 November 2015' => [44, 45],
        '2 November 2015' => [45, 45],
        '8 November 2015' => [45, 46],
        '3 January 2016' => [53, 1],
    ];

    protected function setUp(): void
    {
        $this->Object = new WeekStart();
        $this->PDO = \DB::getInstance();
    }

    public function testNoneSet(): void
    {
        $this->assertTrue($this->Object->isMonday());
        $this->assertEquals(1, $this->Object->value());
        $this->assertFalse($this->Object->isSaturday());
        $this->assertFalse($this->Object->isSunday());
    }

    public function testMonday(): void
    {
        $this->Object->set(WeekStart::MONDAY);

        $this->assertEquals(1, $this->Object->value());
        $this->assertTrue($this->Object->isMonday());
        $this->assertFalse($this->Object->isSaturday());
        $this->assertFalse($this->Object->isSunday());
    }

    public function testSunday(): void
    {
        $this->Object->set(WeekStart::SUNDAY);

        $this->assertEquals(0, $this->Object->value());
        $this->assertFalse($this->Object->isMonday());
        $this->assertFalse($this->Object->isSaturday());
        $this->assertTrue($this->Object->isSunday());
    }

    public function testWeekNumberForMonday(): void
    {
        $this->Object->set(WeekStart::MONDAY);

        $this->runTestsForTestData(0);
    }

    public function testWeekNumberForSunday(): void
    {
        $this->Object->set(WeekStart::SUNDAY);

        $this->runTestsForTestData(1);
    }

    protected function runTestsForTestData(int $expectedWeekIndex): void
    {
        foreach ($this->TestDates as $dateString => $week) {
            $this->assertEquals(
                $week[$expectedWeekIndex],
                $this->Object->phpWeek(strtotime($dateString)),
                'PHP Week number check failed for "' . $dateString . '".'
            );

            $this->assertEquals(
                $week[$expectedWeekIndex],
                $this->PDO->query('SELECT ' . $this->Object->mysqlWeek('"' . date('Y-m-d', strtotime($dateString)) . '"'))->fetchColumn(),
                'SQL Week number check failed for "' . $dateString . '".'
            );
        }
    }
}
