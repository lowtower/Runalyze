<?php

declare(strict_types=1);

namespace App\Tests\Bridge\Activity\Calculation;

use App\Bridge\Activity\Calculation\PaceCalculator;
use App\Component\Activity\Data\TrackSeries;
use App\Entity\Trackdata;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class PaceCalculatorTest extends TestCase
{
    private PaceCalculator $calculator;

    protected function setUp(): void
    {
        $this->calculator = new PaceCalculator();
    }

    private function createTrackdata(bool $hasTime, bool $hasDistance): Trackdata&MockObject
    {
        $trackData = $this->createMock(Trackdata::class);
        $trackData->method('hasTime')
            ->willReturn($hasTime);
        $trackData->method('hasDistance')
            ->willReturn($hasDistance);

        return $trackData;
    }

    public function testCalculateForSetsPaceToNullWhenTrackdataHasNoTime(): void
    {
        $trackData = $this->createTrackdata(false, true);

        $trackData->expects($this->once())->method('setPace')->with(null);

        $trackData->expects($this->never())->method('getTime');
        $trackData->expects($this->never())->method('getDistance');

        $this->calculator->calculateFor($trackData);
    }

    public function testCalculateForSetsPaceToNullWhenTrackdataHasNoDistance(): void
    {
        $trackData = $this->createTrackdata(true, false);

        $trackData->expects($this->once())->method('setPace')->with(null);

        $trackData->expects($this->never())->method('getTime');
        $trackData->expects($this->never())->method('getDistance');

        $this->calculator->calculateFor($trackData);
    }

    public function testCalculateForSetsPaceToNullWhenBothConditionsFail(): void
    {
        $trackData = $this->createTrackdata(false, false);

        $trackData->expects($this->once())->method('setPace')->with(null);

        $this->calculator->calculateFor($trackData);
    }

    public function testCalculatesPaceForRecordedSamples(): void
    {
        $trackData = new Trackdata();
        $trackData->setTime([0, 7, 16]);
        $trackData->setDistance([0.0, 1.0, 2.0]);

        $this->calculator->calculateFor($trackData);

        $this->assertEquals([7, 7, 9], $trackData->getPace());
    }

    public function testNoDistanceGiven(): void
    {
        $trackData = new TrackSeries([
            TrackSeries::TIME => [0, 7, 16, 20, 24, 25, 30, 40, 60, 66],
        ]);

        $this->assertEquals([], PaceCalculator::calculateSeries($trackData));
    }

    public function testNothingSpecialToDo(): void
    {
        $trackData = new TrackSeries([
            TrackSeries::TIME => [0, 7, 16, 20, 24, 25, 30, 40, 60, 66],
            TrackSeries::DISTANCE => [0, 1, 2, 3, 4, 5, 6, 7, 8, 9],
        ]);

        $this->assertEquals([
            7, 7, 9, 4, 4, 1, 5, 10, 20, 6,
        ], PaceCalculator::calculateSeries($trackData));
    }

    public function testSmoothPaceForRuntasticData(): void
    {
        $trackData = new TrackSeries([
            TrackSeries::TIME => [0, 25, 27, 31, 32, 35, 37, 39, 45, 50],
            TrackSeries::DISTANCE => [0.0, 0.0, 0.0, 0.052, 0.052, 0.052, 0.052, 0.052, 0.071, 0.085],
        ]);

        $this->assertEquals([
            596, 596, 596, 596, 737, 737, 737, 737, 737, 357,
        ], PaceCalculator::calculateSeries($trackData));
    }

    public function testFirstSectionEndsAtTheMinimalDistanceFromZero(): void
    {
        $trackData = new TrackSeries([
            TrackSeries::TIME => [0, 10, 40],
            TrackSeries::DISTANCE => [0.0005, 0.001, 0.002],
        ]);

        $this->assertEquals([20000, 20000, 30000], PaceCalculator::calculateSeries($trackData));
    }

    public function testPaceOfSectionsKeepsTheNumberOfPoints(): void
    {
        $trackData = new TrackSeries([
            TrackSeries::TIME => [0, 7, 16, 20, 24, 25, 30, 40, 60, 66],
            TrackSeries::DISTANCE => [0, 1, 2, 3, 4, 5, 6, 7, 8, 9],
        ]);

        $this->assertEquals([
            7, 7, 7, 3, 3, 3, 12, 12, 12, 0,
        ], PaceCalculator::calculateSeriesInSections($trackData, 3));
        $this->assertEquals([
            7, 7, 7, 7, 7, 7, 7, 7, 7, 7,
        ], PaceCalculator::calculateSeriesInSections($trackData, 10));
    }

    public function testNoPaceOfSectionsWithoutDistance(): void
    {
        $this->assertSame([], PaceCalculator::calculateSeriesInSections(new TrackSeries([
            TrackSeries::TIME => [0, 7, 16],
        ]), 2));
    }
}
