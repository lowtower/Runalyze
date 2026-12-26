<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Tool;

use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Tool\BestSubSegmentsStatistics;
use Runalyze\Bundle\CoreBundle\Component\Math\SubSegmentMaximization;

#[\PHPUnit\Framework\Attributes\Group('default')]
final class BestSubSegmentsStatisticsTest extends TestCase
{
    /**
     * @param int[] $time
     * @param float[] $distance
     */
    private function trackWith(array $time, array $distance): TrackSeries
    {
        return new TrackSeries([
            TrackSeries::TIME => $time,
            TrackSeries::DISTANCE => $distance,
        ]);
    }

    public function testConstructorThrowsWhenTimeIsMissing(): void
    {
        $trackdata = $this->trackWith([], [0.0, 1.0]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Provided trackdata object must have time and distance array.');

        new BestSubSegmentsStatistics($trackdata);
    }

    public function testConstructorThrowsWhenDistanceIsMissing(): void
    {
        $trackdata = $this->trackWith([0, 1], []);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Provided trackdata object must have time and distance array.');

        new BestSubSegmentsStatistics($trackdata);
    }

    public function testConstructorSucceedsWhenBothTimeAndDistanceArePresent(): void
    {
        $trackdata = $this->trackWith([0, 1, 2], [0.0, 1.0, 2.0]);

        $stats = new BestSubSegmentsStatistics($trackdata);

        $this->assertSame([], $stats->getDistances());
        $this->assertSame([], $stats->getTimes());
        $this->assertNull($stats->getDistanceSegments());
        $this->assertNull($stats->getTimeSegments());
    }

    public function testSetAndGetDistancesToAnalyze(): void
    {
        $stats = new BestSubSegmentsStatistics($this->trackWith([0, 1], [0.0, 1.0]));

        $stats->setDistancesToAnalyze([1000, 5000]);

        $this->assertSame([1000, 5000], $stats->getDistances());
    }

    public function testSetAndGetTimesToAnalyze(): void
    {
        $stats = new BestSubSegmentsStatistics($this->trackWith([0, 1], [0.0, 1.0]));

        $stats->setTimesToAnalyze([300, 600]);

        $this->assertSame([300, 600], $stats->getTimes());
    }

    public function testGetDistancesDefaultsToEmptyArray(): void
    {
        $stats = new BestSubSegmentsStatistics($this->trackWith([0, 1], [0.0, 1.0]));

        $this->assertSame([], $stats->getDistances());
    }

    public function testGetTimesDefaultsToEmptyArray(): void
    {
        $stats = new BestSubSegmentsStatistics($this->trackWith([0, 1], [0.0, 1.0]));

        $this->assertSame([], $stats->getTimes());
    }

    public function testGetDistanceSegmentsReturnsNullBeforeFindSegmentsIsCalled(): void
    {
        $stats = new BestSubSegmentsStatistics($this->trackWith([0, 1], [0.0, 1.0]));

        $this->assertNull($stats->getDistanceSegments());
    }

    public function testGetTimeSegmentsReturnsNullBeforeFindSegmentsIsCalled(): void
    {
        $stats = new BestSubSegmentsStatistics($this->trackWith([0, 1], [0.0, 1.0]));

        $this->assertNull($stats->getTimeSegments());
    }

    public function testFindSegmentsComputesDeltasAndMinimizesTimeForDistanceSegments(): void
    {
        $trackdata = $this->trackWith(
            time: [0, 10, 20, 30],
            distance: [0, 100, 300, 350]
        );

        $stats = new BestSubSegmentsStatistics($trackdata);
        $stats->setDistancesToAnalyze([100]);
        $stats->findDistanceSegments();

        $distanceSegments = $stats->getDistanceSegments();
        $this->assertInstanceOf(SubSegmentMaximization::class, $distanceSegments);
        $this->assertTrue($distanceSegments->hasMaximumForLengthIndex(0));
        $this->assertEqualsWithDelta(5.0, $distanceSegments->getMaximumForLengthIndex(0), PHP_FLOAT_EPSILON);
    }

    public function testFindSegmentsComputesDeltasAndMaximizesDistanceForTimeSegments(): void
    {
        $trackdata = $this->trackWith(
            time: [0, 10, 20, 30],
            distance: [0, 100, 300, 350]
        );

        $stats = new BestSubSegmentsStatistics($trackdata);
        $stats->setTimesToAnalyze([10]);
        $stats->findTimeSegments();

        $timeSegments = $stats->getTimeSegments();
        $this->assertInstanceOf(SubSegmentMaximization::class, $timeSegments);
        $this->assertTrue($timeSegments->hasMaximumForLengthIndex(0));
        $this->assertEqualsWithDelta(200.0, $timeSegments->getMaximumForLengthIndex(0), PHP_FLOAT_EPSILON);
    }

    public function testFindSegmentsLeavesFirstDeltaAsRawStartingValue(): void
    {
        $trackdata = $this->trackWith(
            time: [100, 110],
            distance: [9999.0, 10009.0]
        );

        $stats = new BestSubSegmentsStatistics($trackdata);
        $stats->setTimesToAnalyze([10]);
        $stats->findTimeSegments();

        $timeSegments = $stats->getTimeSegments();
        $this->assertInstanceOf(SubSegmentMaximization::class, $timeSegments);
        $this->assertEqualsWithDelta(999.9, $timeSegments->getMaximumForLengthIndex(0), 0.0001);
    }
}
