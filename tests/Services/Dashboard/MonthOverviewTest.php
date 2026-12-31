<?php

declare(strict_types=1);

namespace App\Tests\Services\Dashboard;

use App\Component\Date\LocalTime;
use App\Services\Dashboard\DistanceGoal;
use App\Services\Dashboard\MonthDistance;
use App\Services\Dashboard\MonthOverview;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class MonthOverviewTest extends TestCase
{
    /**
     * @param non-empty-array<string, float> $distances by start of the month
     */
    private function months(array $distances, ?float $goal = null, string $today = '2026-12-22'): MonthOverview
    {
        $months = [];

        foreach ($distances as $start => $distance) {
            $months[] = new MonthDistance(LocalTime::fromString($start), $distance);
        }

        return new MonthOverview($months, LocalTime::fromString($today), new DistanceGoal(1, 'Running', $goal));
    }

    #[TestWith(['2026-12-22', 8.0])]
    #[TestWith(['2026-12-31', 80.0])]
    public function testTheRestOfTheGoalIsSpreadOverTheRemainingDaysIncludingToday(string $today, float $expected): void
    {
        $this->assertEqualsWithDelta($expected, $this->months([
            '2026-12-01' => 100.0,
        ], 180.0, $today)->neededPerDay(), 1e-9);
    }

    #[TestWith([180.0, 180.0, '2026-12-22'])]
    #[TestWith([100.0, null, '2026-12-22'])]
    #[TestWith([100.0, 180.0, '2027-01-01'])]
    #[TestWith([100.0, 180.0, '2025-12-22'])]
    public function testNothingIsNeededForAReachedMissingOrOtherGoal(float $distance, ?float $goal, string $today): void
    {
        $this->assertNull($this->months([
            '2026-12-01' => $distance,
        ], $goal, $today)->neededPerDay());
    }

    public function testMonthsReachTheGoalIndependently(): void
    {
        $overview = $this->months([
            '2026-11-01' => 180.0,
            '2026-12-01' => 179.9,
        ], 180.0);

        $this->assertTrue($overview->reachesGoal($overview->months[0]));
        $this->assertFalse($overview->reachesGoal($overview->selected()));
    }

    /**
     * @param non-empty-array<string, float> $distances
     */
    #[TestWith([[
        '2026-11-01' => 200.0,
        '2026-12-01' => 100.0,
    ], 180.0, 210.0])]
    #[TestWith([[
        '2026-11-01' => 50.0,
        '2026-12-01' => 100.0,
    ], 200.0, 210.0])]
    #[TestWith([[
        '2026-12-01' => 0.0,
    ], null, 1.0])]
    public function testTheScaleContainsTheGoalAndAllMonths(array $distances, ?float $goal, float $expected): void
    {
        $this->assertEqualsWithDelta($expected, $this->months($distances, $goal)->scale(), 1e-9);
    }

    public function testAMonthEndsWithItsLastSecond(): void
    {
        $this->assertSame('2024-02-29 23:59:59', new MonthDistance(LocalTime::fromString('2024-02-01'), 0.0)->end()->format('Y-m-d H:i:s'));
    }
}
