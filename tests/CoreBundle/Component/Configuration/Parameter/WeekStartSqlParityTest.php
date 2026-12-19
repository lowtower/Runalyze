<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration\Parameter;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\WeekStart;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('dependsOn')]
#[Group('requiresKernel')]
#[Group('requiresDoctrine')]
#[Group('dependsOnOldDatabase')]
final class WeekStartSqlParityTest extends KernelTestCase
{
    protected WeekStart $Object;

    private Connection $connection;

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
        parent::setUp();

        $this->Object = new WeekStart(new FakeTranslator());
        $connection = self::getContainer()->get('doctrine.dbal.unittest_connection');
        $this->assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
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

    public function testYearWeekAcrossIsoYearBoundaries(): void
    {
        foreach ([
            '2016-01-03' => [201553, 201601],
            '2023-12-31' => [202352, 202401],
        ] as $date => [$monday, $sunday]) {
            $this->Object->set(WeekStart::MONDAY);
            $this->assertEquals($monday, $this->connection->fetchOne('SELECT ' . $this->Object->mysqlYearWeek('?'), [$date]));

            $this->Object->set(WeekStart::SUNDAY);
            $this->assertEquals($sunday, $this->connection->fetchOne('SELECT ' . $this->Object->mysqlYearWeek('?'), [$date]));
        }
    }

    protected function runTestsForTestData(int $expectedWeekIndex): void
    {
        foreach ($this->TestDates as $dateString => $week) {
            $this->assertEquals(
                $week[$expectedWeekIndex],
                $this->Object->phpWeek(strtotime($dateString)),
                'PHP Week number check failed for "' . $dateString . '".'
            );

            $this->assertEquals($week[$expectedWeekIndex], $this->Object->phpWeek((int) strtotime($dateString . ' UTC'), true));

            $this->assertEquals(
                $week[$expectedWeekIndex],
                $this->connection->fetchOne('SELECT ' . $this->Object->mysqlWeek('?'), [date('Y-m-d', strtotime($dateString))]),
                'SQL Week number check failed for "' . $dateString . '".'
            );
        }
    }
}
