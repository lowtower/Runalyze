<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\BestEffort;

use App\Component\Activity\BestEffort\BestEffortCalculator;
use App\Component\Activity\BestEffort\CriticalSpeed;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CriticalSpeedTest extends TestCase
{
    private const array TIMES = [
        400 => 75.0,
        800 => 175.0,
        5000 => 1225.0,
    ];

    public function testIsTheSlopeOfTheLineThroughTheBestTimes(): void
    {
        $this->assertEqualsWithDelta(250.0, CriticalSpeed::pace(self::TIMES), 0.001);
    }

    public function testIsTheRegressionOfTimesThatAreNotOnALine(): void
    {
        $this->assertEqualsWithDelta(254.837, CriticalSpeed::pace([
            400 => 78.0,
            800 => 168.0,
            5000 => 1245.0,
        ]), 0.001);
    }

    public function testIgnoresOtherDistances(): void
    {
        $this->assertSame(CriticalSpeed::pace(self::TIMES), CriticalSpeed::pace(self::TIMES + [
            10000 => 3000.0,
        ]));
    }

    #[TestWith([400])]
    #[TestWith([800])]
    #[TestWith([5000])]
    public function testNeedsAllDistances(int $missing): void
    {
        $this->assertNull(CriticalSpeed::pace(array_diff_key(self::TIMES, [
            $missing => true,
        ])));
    }

    public function testHasNoValueForEqualTimes(): void
    {
        $this->assertNull(CriticalSpeed::pace(array_fill_keys(CriticalSpeed::DISTANCES, 100.0)));
    }

    public function testUsesStoredDistances(): void
    {
        $this->assertSame([], array_diff(CriticalSpeed::DISTANCES, BestEffortCalculator::DISTANCES));
    }

    #[TestWith(['2026-01-10 00:00:00', true])]
    #[TestWith(['2026-01-09 23:59:59', false])]
    #[TestWith(['2026-05-01 23:59:59', true])]
    #[TestWith(['2026-05-02 00:00:00', false])]
    public function testUsesTheBestTimesOfSixteenWeeksUntilToday(string $date, bool $isUsed): void
    {
        $this->assertSame($isUsed, $this->paceByMonth([
            $date => self::TIMES,
        ], ['2026-05-01'], '2026-05-01')[0] !== null);
    }

    public function testEndsPastMonthsWithTheirLastDay(): void
    {
        $this->assertSame([null, 250.0, null], array_map(
            static fn (?float $pace): ?float => $pace === null ? null : round($pace, 3),
            $this->paceByMonth([
                '2026-02-28 23:59:59' => self::TIMES,
            ], ['2026-01-01', '2026-02-01', '2026-07-01'], '2026-06-15')
        ));
    }

    public function testCombinesTheBestTimesOfSeveralActivities(): void
    {
        $pace = $this->paceByMonth([
            '2026-01-05' => [
                400 => 75.0,
                800 => 200.0,
                5000 => 1400.0,
            ],
            '2026-01-15' => [
                400 => 90.0,
                800 => 175.0,
                5000 => 1225.0,
            ],
        ], ['2026-01-01'], '2026-06-15');

        $this->assertEqualsWithDelta(250.0, $pace[0], 0.001);
    }

    /**
     * @param array<string, array<int, float>> $timesByDate
     * @param list<string> $months
     * @return list<?float>
     */
    private function paceByMonth(array $timesByDate, array $months, string $today): array
    {
        $date = static fn (string $date): DateTimeImmutable => new DateTimeImmutable($date, new DateTimeZone('UTC'));
        $efforts = [];
        foreach ($timesByDate as $day => $times) {
            foreach ($times as $distance => $time) {
                $efforts[] = [
                    'length' => $distance,
                    'value' => $time,
                    'time' => $date($day)->getTimestamp(),
                ];
            }
        }

        return CriticalSpeed::paceByMonth($efforts, array_map($date, $months), $date($today));
    }
}
