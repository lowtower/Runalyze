<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Data;

use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeriesLoop;

#[Group('default')]
final class TrackSeriesLoopTest extends \PHPUnit\Framework\TestCase
{
    public function testSimpleLoop(): void
    {
        $Loop = new TrackSeriesLoop(new TrackSeries([
            TrackSeries::TIME => [0, 1, 2, 3, 4, 5],
        ]));

        $i = 0;
        while ($Loop->nextStep()) {
            $i++;
            $this->assertSame($i, $Loop->time());
        }

        $this->assertTrue($Loop->isAtEnd());
    }

    public function testReset(): void
    {
        $Loop = new TrackSeriesLoop(new TrackSeries([
            TrackSeries::TIME => [0, 1, 2, 3, 4, 5],
        ]));

        $Loop->setStepSize(2);

        $Loop->nextStep();
        $this->assertEquals(2, $Loop->current(TrackSeries::TIME));

        $Loop->reset();
        $Loop->nextStep();
        $this->assertEquals(2, $Loop->current(TrackSeries::TIME));
    }

    public function testStepSize(): void
    {
        $Loop = new TrackSeriesLoop(new TrackSeries([
            TrackSeries::TIME => [0, 1, 2, 3, 4, 5],
        ]));

        $Loop->setStepSize(2);

        $Loop->nextStep();
        $this->assertEquals(2, $Loop->current(TrackSeries::TIME));

        $Loop->nextStep();
        $this->assertEquals(4, $Loop->current(TrackSeries::TIME));

        $Loop->nextStep();
        $this->assertEquals(5, $Loop->current(TrackSeries::TIME));

        $Loop->nextStep();
        $this->assertEquals(5, $Loop->current(TrackSeries::TIME));
    }

    public function testStatistics(): void
    {
        $Loop = new TrackSeriesLoop(new TrackSeries([
            TrackSeries::TIME => [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10],
            TrackSeries::HEARTRATE => [0, 80, 85, 90, 95, 100, 90, 90, 90, 90, 90],
        ]));
        $Loop->setStepSize(5);
        $Loop->nextStep();
        $this->assertEquals(5, $Loop->current(TrackSeries::TIME));
        $this->assertEquals(5, $Loop->difference(TrackSeries::TIME));
        $this->assertEquals(15, $Loop->sum(TrackSeries::TIME));
        $this->assertEquals(90, $Loop->average(TrackSeries::HEARTRATE));
        $this->assertEquals(0, $Loop->distance());
        $this->assertEquals(0, $Loop->difference(TrackSeries::DISTANCE));
        $this->assertEquals(0, $Loop->sum(TrackSeries::DISTANCE));
        $this->assertEquals(0, $Loop->average(TrackSeries::DISTANCE));

        $Loop->nextStep();
    }

    public function testDistanceMove(): void
    {
        $Loop = new TrackSeriesLoop(new TrackSeries([
            TrackSeries::DISTANCE => [0, 0.5, 1.0, 2.0, 3.0, 3.2, 3.5, 3.7, 4.0],
        ]));

        $Loop->nextKilometer();
        $this->assertEqualsWithDelta(1.0, $Loop->distance(), PHP_FLOAT_EPSILON);
        $Loop->nextKilometer();
        $this->assertEqualsWithDelta(2.0, $Loop->distance(), PHP_FLOAT_EPSILON);
        $Loop->moveDistance(0.4);
        $this->assertEqualsWithDelta(3.0, $Loop->distance(), PHP_FLOAT_EPSILON);
        $Loop->moveDistance(0.4);
        $this->assertEqualsWithDelta(3.5, $Loop->distance(), PHP_FLOAT_EPSILON);

        $Loop->reset();
        $Loop->moveToDistance(2.9);
        $this->assertEqualsWithDelta(3.0, $Loop->current(TrackSeries::DISTANCE), PHP_FLOAT_EPSILON);
        $Loop->moveToDistance(3.7);
        $this->assertEqualsWithDelta(3.7, $Loop->current(TrackSeries::DISTANCE), PHP_FLOAT_EPSILON);
    }

    public function testMoveToDistanceStillUsesFirstPointAtOrAfterTarget(): void
    {
        $Loop = new TrackSeriesLoop(new TrackSeries([
            TrackSeries::DISTANCE => [0.0, 3.0, 3.2, 3.5, 3.7],
        ]));

        $Loop->moveToDistance(3.4);
        $this->assertEqualsWithDelta(3.5, $Loop->current(TrackSeries::DISTANCE), PHP_FLOAT_EPSILON);
    }

    public function testMoveToTimeBeforeOrAtUsesPreviousValueForSparseData(): void
    {
        $Loop = new TrackSeriesLoop(new TrackSeries([
            TrackSeries::TIME => [0, 569, 608, 642, 680],
        ]));
        $Loop->moveToTimeBeforeOrAt(610);

        $this->assertEquals(608, $Loop->current(TrackSeries::TIME));
    }

    public function testMoveToTimeBeforeOrAtKeepsExactMatch(): void
    {
        $Loop = new TrackSeriesLoop(new TrackSeries([
            TrackSeries::TIME => [0, 569, 608, 642],
        ]));
        $Loop->moveToTimeBeforeOrAt(608);

        $this->assertEquals(608, $Loop->current(TrackSeries::TIME));
    }

    public function testMoveToTimeBeforeOrAtAdvancesPastPreviousBoundary(): void
    {
        $Loop = new TrackSeriesLoop(new TrackSeries([
            TrackSeries::TIME => [0, 569, 608, 642],
        ]));

        $Loop->moveToTimeBeforeOrAt(610);
        $this->assertEquals(608, $Loop->current(TrackSeries::TIME));

        $Loop->moveToTimeBeforeOrAt(620);
        $this->assertEquals(642, $Loop->current(TrackSeries::TIME));
    }

    public function testDifferenceAfterMoveToTimeBeforeOrAt(): void
    {
        $Loop = new TrackSeriesLoop(new TrackSeries([
            TrackSeries::TIME => [0, 569, 608, 642, 680],
        ]));

        $Loop->moveToTimeBeforeOrAt(610);
        // First range: 608 - 0.
        $this->assertEquals(608, $Loop->difference(TrackSeries::TIME));

        $Loop->moveToTimeBeforeOrAt(670);
        // The previous point before 670 is 642.
        // Difference: 642 - 608.
        $this->assertEquals(34, $Loop->difference(TrackSeries::TIME));
    }

    public function testInvalidMovingTo(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $Loop = new TrackSeriesLoop(new TrackSeries());
        $Loop->moveToTime(100);
    }

    public function testMoveToTimeBeforeOrAtAtEnd(): void
    {
        $Loop = new TrackSeriesLoop(new TrackSeries([
            TrackSeries::TIME => [0, 569, 608, 642, 680],
        ]));

        $Loop->moveToTimeBeforeOrAt(1000);
        $this->assertEquals(680, $Loop->current(TrackSeries::TIME));
        $this->assertTrue($Loop->isAtEnd());
    }

    public function testMoveToTimeBeforeOrAtAfterReset(): void
    {
        $Loop = new TrackSeriesLoop(new TrackSeries([
            TrackSeries::TIME => [0, 569, 608, 642, 680],
        ]));

        $Loop->moveToTimeBeforeOrAt(610);
        $this->assertEquals(608, $Loop->current(TrackSeries::TIME));

        $Loop->reset();
        $Loop->moveToTimeBeforeOrAt(650);
        $this->assertEquals(642, $Loop->current(TrackSeries::TIME));
    }

    public function testMoveToTimeBeforeOrAtWithoutTimeData(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $Loop = new TrackSeriesLoop(new TrackSeries());
        $Loop->moveToTimeBeforeOrAt(100);
    }

    public function testMoveByFractionalDistanceAdvancesLoop(): void
    {
        $loop = new TrackSeriesLoop(new TrackSeries([
            TrackSeries::DISTANCE => [0.1, 0.2, 0.3],
        ]));

        $loop->move(TrackSeries::DISTANCE, 0.001);

        $this->assertSame(1, $loop->index());
        $this->assertSame(0, $loop->lastIndex());
    }
}
