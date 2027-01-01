<?php

declare(strict_types=1);

namespace App\Tests\Services\Dashboard;

use App\Component\Activity\ActivitySummary;
use App\Component\Date\LocalTime;
use App\Component\Unit\PaceUnit;
use App\Services\Dashboard\SportTotals;
use App\Services\Dashboard\WeekOverview;
use App\Services\Dashboard\WeekOverviewDay;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class WeekOverviewTest extends TestCase
{
    private const int RUNNING = 1;

    private const int CYCLING = 2;

    private function activity(string $time, ?float $distance, int $sportId = self::RUNNING): ActivitySummary
    {
        return new ActivitySummary(1, 'Activity', LocalTime::fromString($time), $sportId, $sportId === self::RUNNING ? 'Running' : 'Cycling', $sportId === self::RUNNING ? 'icons8-Running' : 'icons8-Regular-Biking', PaceUnit::SecondsPerKilometer, 3000.0, $distance, 140, 100, 50);
    }

    /**
     * @param list<ActivitySummary> $activities
     */
    private function week(array $activities = [], ?float $goal = null, string $today = '2026-12-17', string $start = '2026-12-14'): WeekOverview
    {
        $start = LocalTime::fromString($start);

        return new WeekOverview($start, $start->modify('+6 days')->setTime(23, 59, 59), LocalTime::fromString($today), $activities, self::RUNNING, 'Running', $goal);
    }

    public function testActivitiesBelongToTheirDay(): void
    {
        $first = $this->activity('2026-12-14 00:00:00', 5.0);
        $second = $this->activity('2026-12-14 23:59:59', 6.0);
        $last = $this->activity('2026-12-20 23:59:59', 7.0);

        $days = $this->week([$first, $second, $last])->days();

        $this->assertSame(
            ['2026-12-14', '2026-12-15', '2026-12-16', '2026-12-17', '2026-12-18', '2026-12-19', '2026-12-20'],
            array_map(static fn (WeekOverviewDay $day): string => $day->date->format('Y-m-d'), $days)
        );
        $this->assertSame([[$first, $second], [], [], [], [], [], [$last]], array_column($days, 'activities'));
        $this->assertSame([false, false, false, true, false, false, false], array_column($days, 'isToday'));
        $this->assertSame([false, false, false, false, true, true, true], array_column($days, 'isFuture'));
    }

    public function testTotalsContainAllSportsAndTheGoalOnlyItsOwn(): void
    {
        $ride = $this->activity('2026-12-16', 40.0, self::CYCLING);
        $week = $this->week([$this->activity('2026-12-14', 10.0), $this->activity('2026-12-15', null), $ride], 40.0);

        $totals = $week->totals();
        $this->assertSame([3, 50.0, 9000.0, 300, 150], [$totals->count, $totals->distance, $totals->duration, $totals->elevation, $totals->trimp]);
        $this->assertEqualsWithDelta(10.0, $week->goalDistance(), 1e-9);
        $this->assertSame(25, $week->goalPercentage());
        $this->assertEqualsWithDelta(30.0, $week->remainingDistance(), 1e-9);
        $this->assertSame($ride, $week->latestActivity());
    }

    public function testTheSportWithTheLongestDurationIsFirst(): void
    {
        $sports = $this->week([
            $this->activity('2026-12-14', 40.0, self::CYCLING),
            $this->activity('2026-12-15', 10.0),
            $this->activity('2026-12-16', 12.0),
        ])->totalsBySport();

        $this->assertSame(['Running', 'Cycling'], array_column($sports, 'name'));
        $this->assertSame(['icons8-Running', 'icons8-Regular-Biking'], array_column($sports, 'icon'));
        $this->assertSame([[2, 22.0], [1, 40.0]], array_map(static fn (SportTotals $sport): array => [$sport->totals->count, $sport->totals->distance], $sports));
    }

    public function testAnAlmostReachedGoalIsNotRoundedUp(): void
    {
        $this->assertSame(99, $this->week([$this->activity('2026-12-14', 59.9)], 60.0)->goalPercentage());
    }

    public function testNothingRemainsOfAnExceededGoal(): void
    {
        $week = $this->week([$this->activity('2026-12-14', 66.0)], 60.0);

        $this->assertSame(110, $week->goalPercentage());
        $this->assertEqualsWithDelta(0.0, $week->remainingDistance(), 1e-9);
    }

    public function testAnEmptyWeekWithoutGoal(): void
    {
        $week = $this->week();

        $this->assertNull($week->goalPercentage());
        $this->assertNull($week->latestActivity());
        $this->assertSame([], $week->totalsBySport());
        $this->assertSame(0, $week->totals()->count);
    }

    #[TestWith(['2026-12-13', false])]
    #[TestWith(['2026-12-14', true])]
    #[TestWith(['2026-12-20', true])]
    #[TestWith(['2026-12-21', false])]
    public function testTheCurrentWeekContainsToday(string $today, bool $isCurrent): void
    {
        $this->assertSame($isCurrent, $this->week(today: $today)->isCurrent());
    }

    #[TestWith(['2026-12-28', 53])]
    #[TestWith(['2026-12-27', 53])]
    #[TestWith(['2027-01-04', 1])]
    public function testTheNumberIsThatOfMostDays(string $start, int $number): void
    {
        $this->assertSame($number, $this->week(start: $start)->number());
    }

    public function testTheNeighborsStartSevenDaysApart(): void
    {
        $week = $this->week();

        $this->assertSame('2026-12-07 00:00', $week->previous()->format('Y-m-d H:i'));
        $this->assertSame('2026-12-21 00:00', $week->next()->format('Y-m-d H:i'));
    }
}
