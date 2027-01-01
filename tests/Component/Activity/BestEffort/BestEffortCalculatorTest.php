<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\BestEffort;

use App\Component\Activity\BestEffort\BestEffortCalculator;
use App\Component\Activity\BestEffort\BestEffortType;
use App\Component\Activity\Data\TrackSeries;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class BestEffortCalculatorTest extends TestCase
{
    private const float SLOW = 0.0025;

    private const float FAST = 0.005;

    public function testFastestSectionIsFoundForEachDistance(): void
    {
        $series = $this->seriesWithSpeeds([...array_fill(0, 200, self::SLOW), ...array_fill(0, 80, self::FAST), ...array_fill(0, 200, self::SLOW)]);

        $this->assertSame([
            400 => 80.0,
            800 => 240.0,
            1000 => 320.0,
        ], $this->efforts($series, BestEffortType::Distance));
    }

    public function testLongestDistanceIsFoundForEachDuration(): void
    {
        $series = $this->seriesWithSpeeds([...array_fill(0, 100, self::SLOW), ...array_fill(0, 60, self::FAST)]);

        $this->assertSame([
            30 => 150.0,
            60 => 300.0,
            120 => 450.0,
        ], $this->efforts($series, BestEffortType::Duration));
    }

    public function testPauseBetweenIntervalsCountsAsTime(): void
    {
        $withoutPause = $this->seriesWithSpeeds(array_fill(0, 200, self::FAST));
        $withPause = $this->seriesWithSpeeds(array_fill(0, 200, self::FAST), [
            TrackSeries::PAUSES => '[{"time":100,"duration":90}]',
        ]);

        $this->assertSame([
            400 => 80.0,
            800 => 160.0,
            1000 => 200.0,
        ], $this->efforts($withoutPause, BestEffortType::Distance));
        $this->assertSame([
            400 => 80.0,
            800 => 250.0,
            1000 => 290.0,
        ], $this->efforts($withPause, BestEffortType::Distance));
    }

    public function testPauseAfterTheLastPointIsIgnored(): void
    {
        $series = $this->seriesWithSpeeds(array_fill(0, 80, self::FAST), [
            TrackSeries::PAUSES => '[{"time":80,"duration":600}]',
        ]);

        $this->assertSame([
            400 => 80.0,
        ], $this->efforts($series, BestEffortType::Distance));
    }

    public function testAveragePowerIsWeightedByTime(): void
    {
        $series = TrackSeries::fromDatabase([
            TrackSeries::TIME => '0|10|30|40',
            TrackSeries::POWER => '0|400|250|100',
        ]);

        $this->assertSame([
            30 => 300.0,
        ], $this->efforts($series, BestEffortType::Power));
    }

    public function testEstimatedPowerIsLeftOut(): void
    {
        $series = $this->seriesWithSpeeds(array_fill(0, 60, self::FAST), [
            TrackSeries::POWER => implode('|', array_fill(0, 61, 200)),
        ]);

        $types = array_column(new BestEffortCalculator()->calculate($series, false), 'type');

        $this->assertContains(BestEffortType::Duration, $types);
        $this->assertNotContains(BestEffortType::Power, $types);
    }

    #[TestWith([0.0, 80.0])]
    #[TestWith([0.1, 52.6])]
    #[TestWith([-0.1, 122.6])]
    public function testTimesAreConvertedToAFlatCourse(float $gradient, float $time): void
    {
        $series = $this->seriesWithSpeeds(array_fill(0, 120, self::FAST));
        $elevations = array_map(static fn (float|int|string|null $distance): float => 500 + 1000 * (float) $distance * $gradient, $series->distance());

        $this->assertEqualsWithDelta([
            400 => $time,
        ], $this->efforts($series, BestEffortType::GradeAdjusted, $elevations), 2.0);
        $this->assertSame([
            400 => 80.0,
        ], $this->efforts($series, BestEffortType::Distance, $elevations));
    }

    public function testCourseWithoutElevationsCountsAsFlat(): void
    {
        $series = $this->seriesWithSpeeds(array_fill(0, 200, self::FAST));

        $flat = [
            400 => 80.0,
            800 => 160.0,
        ];
        $this->assertSame($flat, $this->efforts($series, BestEffortType::GradeAdjusted));
        $this->assertSame($flat, $this->efforts($series, BestEffortType::GradeAdjusted, [100, 500]));
    }

    public function testPausesAreNotConverted(): void
    {
        $withoutPause = $this->seriesWithSpeeds(array_fill(0, 80, self::FAST));
        $withPause = $this->seriesWithSpeeds(array_fill(0, 80, self::FAST), [
            TrackSeries::PAUSES => '[{"time":40,"duration":90}]',
        ]);
        $elevations = range(0, 80);

        $this->assertEqualsWithDelta(
            $this->efforts($withoutPause, BestEffortType::GradeAdjusted, $elevations)[400] + 90.0,
            $this->efforts($withPause, BestEffortType::GradeAdjusted, $elevations)[400],
            0.001
        );
    }

    public function testErrorsOfTheElevationAreLimited(): void
    {
        $series = $this->seriesWithSpeeds(array_fill(0, 80, self::FAST));
        $time = fn (int $climbPerSecond): float => $this->efforts($series, BestEffortType::GradeAdjusted, range(0, 80 * $climbPerSecond, $climbPerSecond))[400];

        $this->assertSame($time(10), $time(20));
    }

    public function testActivityWithoutTimeHasNoBestEfforts(): void
    {
        $this->assertSame([], new BestEffortCalculator()->calculate(TrackSeries::fromDatabase([
            TrackSeries::DISTANCE => '0|1|2',
        ])));
    }

    public function testActivityWithoutMovementHasNoBestEfforts(): void
    {
        $this->assertSame([], new BestEffortCalculator()->calculate(TrackSeries::fromDatabase([
            TrackSeries::TIME => '0|60|120',
            TrackSeries::DISTANCE => '0|0|0',
            TrackSeries::POWER => '0|0|0',
        ])));
    }

    public function testValuesThatCannotBeStoredAreLeftOut(): void
    {
        $series = TrackSeries::fromDatabase([
            TrackSeries::TIME => '0|30',
            TrackSeries::POWER => '0|500000000',
        ]);

        $this->assertSame([], $this->efforts($series, BestEffortType::Power));
    }

    /**
     * @param list<float> $speeds kilometers per second, one value per second
     * @param array<string, string> $additionalSeries
     */
    private function seriesWithSpeeds(array $speeds, array $additionalSeries = []): TrackSeries
    {
        $distances = [0.0];

        foreach ($speeds as $speed) {
            $distances[] = round(end($distances) + $speed, 5);
        }

        return TrackSeries::fromDatabase([
            TrackSeries::TIME => implode('|', array_keys($distances)),
            TrackSeries::DISTANCE => implode('|', $distances),
        ] + $additionalSeries);
    }

    /**
     * @param array<int, float|int> $elevations
     * @return array<int, float>
     */
    private function efforts(TrackSeries $series, BestEffortType $type, array $elevations = []): array
    {
        $efforts = [];

        foreach (new BestEffortCalculator()->calculate($series, elevations: $elevations) as $result) {
            if ($result->type === $type) {
                $efforts[$result->length] = $result->value;
            }
        }

        return $efforts;
    }
}
