<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Tool;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Tool\TrackdataAverages;

#[Group('default')]
final class TrackdataAveragesTest extends TestCase
{
    public function testNoTimeData(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new TrackdataAverages(new TrackSeries([]), []);
    }

    public function testEmptyTimeData(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new TrackdataAverages(
            new TrackSeries([
                TrackSeries::TIME => [0, 0, 0, 0, 0],
            ]),
            []
        );
    }

    public function testInvalidAverageKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $Averages = new TrackdataAverages(
            new TrackSeries([
                TrackSeries::TIME => [1, 2, 3, 4, 5],
            ]),
            [
                TrackSeries::HEARTRATE,
            ]
        );

        $Averages->average(TrackSeries::CADENCE);
    }

    public function testSimpleAverages(): void
    {
        $Averages = new TrackdataAverages(
            new TrackSeries([
                TrackSeries::TIME => [1, 3, 5, 10],
                TrackSeries::HEARTRATE => [120, 130, 140, 150],
            ]),
            [
                TrackSeries::HEARTRATE,
                TrackSeries::CADENCE,
            ]
        );

        $this->assertEquals(141, $Averages->average(TrackSeries::HEARTRATE));
        $this->assertEquals(null, $Averages->average(TrackSeries::CADENCE));
    }

    public function testAveragesWithZero(): void
    {
        $Averages = new TrackdataAverages(
            new TrackSeries([
                TrackSeries::TIME => [1, 3, 5, 10],
                TrackSeries::HEARTRATE => [0, 0, 0, 0],
                TrackSeries::CADENCE => [120, 120, 0, 0],
                TrackSeries::STRIDE_LENGTH => [1, 1, 0, 0],
            ]),
            [
                TrackSeries::HEARTRATE,
                TrackSeries::CADENCE,
                TrackSeries::STRIDE_LENGTH,
            ]
        );

        $this->assertEquals(0, $Averages->average(TrackSeries::HEARTRATE));
        $this->assertEquals(120, $Averages->average(TrackSeries::CADENCE));
        $this->assertEquals(1, $Averages->average(TrackSeries::STRIDE_LENGTH));
    }
}
