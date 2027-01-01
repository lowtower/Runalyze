<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\Tool;

use App\Component\Activity\Data\TrackSeries;
use App\Component\Activity\Tool\AerobicDecoupling;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class AerobicDecouplingTest extends TestCase
{
    public function testRisingHeartRateAtTheSamePace(): void
    {
        $decoupling = AerobicDecoupling::ofPace($this->track(array_fill(0, 360, 3.0), [...array_fill(0, 180, 140), ...array_fill(0, 180, 150)]));

        $this->assertInstanceOf(AerobicDecoupling::class, $decoupling);
        $this->assertEqualsWithDelta(6.67, $decoupling->percentage(), 0.01);
        $this->assertEqualsWithDelta([3.0, 3.0, 140.0, 150.0], [$decoupling->firstOutput, $decoupling->secondOutput, $decoupling->firstHeartRate, $decoupling->secondHeartRate], 0.001);
        $this->assertSame(3600, $decoupling->duration);
    }

    public function testFasterSecondHalfAtTheSameHeartRateIsNegative(): void
    {
        $decoupling = AerobicDecoupling::ofPace($this->track([...array_fill(0, 180, 3.0), ...array_fill(0, 180, 3.15)], array_fill(0, 360, 140)));

        $this->assertEqualsWithDelta(-5.0, $decoupling?->percentage(), 0.01);
    }

    public function testClimbInTheSecondHalfIsAdjusted(): void
    {
        $series = $this->track(array_fill(0, 360, 3.0), array_fill(0, 360, 140));
        $elevations = [...array_fill(0, 180, 0.0), ...array_map(static fn (int $point): float => $point * 0.6, range(1, 180))];

        $this->assertEqualsWithDelta(0.0, AerobicDecoupling::ofPace($series)?->percentage(), 0.01);
        $this->assertLessThan(-5.0, AerobicDecoupling::ofPace($series, $elevations)?->percentage());
    }

    public function testComparesPowerWithHeartRate(): void
    {
        $decoupling = AerobicDecoupling::ofPower(new TrackSeries([
            TrackSeries::TIME => range(10, 3600, 10),
            TrackSeries::POWER => [...array_fill(0, 180, 200), ...array_fill(0, 180, 190)],
            TrackSeries::HEARTRATE => array_fill(0, 360, 140),
        ]));

        $this->assertEqualsWithDelta(5.0, $decoupling?->percentage(), 0.01);
    }

    public function testPointsWithoutHeartRateAreIgnored(): void
    {
        $decoupling = AerobicDecoupling::ofPace($this->track(array_fill(0, 400, 3.0), [...array_fill(0, 200, 140), ...array_fill(0, 20, 0), ...array_fill(0, 180, 140)]));

        $this->assertEqualsWithDelta(0.0, $decoupling?->percentage(), 0.01);
    }

    public function testCourseComparesEachMinuteWithTheFirstHalf(): void
    {
        $decoupling = AerobicDecoupling::ofPace($this->track(array_fill(0, 360, 3.0), [...array_fill(0, 180, 140), ...array_fill(0, 180, 150)]));

        $this->assertInstanceOf(AerobicDecoupling::class, $decoupling);
        $this->assertSame(range(30, 3570, 60), array_keys($decoupling->course));
        [$course, $heartRates] = [array_column($decoupling->course, 0), array_column($decoupling->course, 1)];
        $this->assertEqualsWithDelta([...array_fill(0, 25, 0.0), ...array_fill(0, 25, 6.67)], [...array_slice($course, 0, 25), ...array_slice($course, 35)], 0.01);
        $this->assertEqualsWithDelta([...array_fill(0, 25, 0.0), ...array_fill(0, 25, 7.14)], [...array_slice($heartRates, 0, 25), ...array_slice($heartRates, 35)], 0.01);
        $this->assertEqualsWithDelta([3.75, 3.90], $decoupling->course[30 * 60 + 30], 0.01, 'average of five minutes from the first and six from the second half');
    }

    public function testShortActivityHasNoValue(): void
    {
        $this->assertNull(AerobicDecoupling::ofPace($this->track(array_fill(0, 359, 3.0), array_fill(0, 359, 140))));
    }

    #[TestWith([3.5, true], 'changes of pace within an endurance run')]
    #[TestWith([5.0, false], 'fast intervals')]
    public function testOnlySteadyActivitiesHaveAValue(float $fast, bool $hasValue): void
    {
        $speeds = array_map(static fn (int $point): float => intdiv($point, 18) % 2 === 0 ? 3.0 : $fast, range(0, 359));

        $this->assertSame($hasValue, AerobicDecoupling::ofPace($this->track($speeds, array_fill(0, 360, 140))) instanceof AerobicDecoupling);
    }

    #[TestWith([TrackSeries::TIME])]
    #[TestWith([TrackSeries::DISTANCE])]
    #[TestWith([TrackSeries::HEARTRATE])]
    public function testMissingSeriesHaveNoValue(string $missing): void
    {
        $this->assertNull(AerobicDecoupling::ofPace(new TrackSeries(array_diff_key([
            TrackSeries::TIME => range(10, 3600, 10),
            TrackSeries::DISTANCE => range(0.03, 10.8, 0.03),
            TrackSeries::HEARTRATE => array_fill(0, 360, 140),
        ], [
            $missing => true,
        ]))));
    }

    public function testStandingStillHasNoValue(): void
    {
        $this->assertNull(AerobicDecoupling::ofPace($this->track([...array_fill(0, 180, 3.0), ...array_fill(0, 180, 0.0)], array_fill(0, 360, 140))));
        $this->assertNull(AerobicDecoupling::ofPower($this->track(array_fill(0, 360, 3.0), array_fill(0, 360, 140))));
    }

    /**
     * @param list<float> $speeds speed of each ten seconds [m/s]
     * @param list<int> $heartRates
     */
    private function track(array $speeds, array $heartRates): TrackSeries
    {
        $distance = 0.0;
        $distances = [];
        foreach ($speeds as $speed) {
            $distance += 10 * $speed / 1000;
            $distances[] = $distance;
        }

        return new TrackSeries([
            TrackSeries::TIME => range(10, 10 * count($speeds), 10),
            TrackSeries::DISTANCE => $distances,
            TrackSeries::HEARTRATE => $heartRates,
        ]);
    }
}
