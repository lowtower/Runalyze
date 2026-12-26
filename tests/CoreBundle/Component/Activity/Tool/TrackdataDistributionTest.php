<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Tool;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Tool\TrackdataDistribution;

#[Group('default')]
final class TrackdataDistributionTest extends TestCase
{
    public function testSimpleArray(): void
    {
        $Dist = new TrackdataDistribution(
            new TrackSeries([
                TrackSeries::TIME => [30, 60, 90, 120, 150, 180, 210, 240, 270, 300],
                TrackSeries::HEARTRATE => [120, 120, 150, 150, 150, 180, 150, 180, 150, 120],
                TrackSeries::DISTANCE => [0.1, 0.2, 0.35, 0.50, 0.65, 0.85, 1.0, 1.2, 1.35, 1.45],
                TrackSeries::CADENCE => [80, 84, 85, 90, 95, 100, 95, 100, 95, 85],
                TrackSeries::GROUNDCONTACT => [200, 185, 170, 160, 150, 120, 200, 120, 200, 200],
            ]),
            TrackSeries::HEARTRATE,
            [TrackSeries::DISTANCE],
            [TrackSeries::CADENCE, TrackSeries::GROUNDCONTACT]
        );

        $this->assertEquals([
            120 => 90,
            150 => 150,
            180 => 60,
        ], $Dist->histogram());

        $this->assertEqualsWithDelta([
            120 => [
                TrackSeries::DISTANCE => 0.3,
                TrackSeries::CADENCE => 83,
                TrackSeries::GROUNDCONTACT => 195,
            ],
            150 => [
                TrackSeries::DISTANCE => 0.75,
                TrackSeries::CADENCE => 92,
                TrackSeries::GROUNDCONTACT => 176,
            ],
            180 => [
                TrackSeries::DISTANCE => 0.4,
                TrackSeries::CADENCE => 100,
                TrackSeries::GROUNDCONTACT => 120,
            ],
        ], $Dist->data(), 0.0001);
    }

    public function testMissingValuesAndSeriesAreIgnored(): void
    {
        $distribution = new TrackdataDistribution(
            new TrackSeries([
                TrackSeries::TIME => [10, 20, 30],
                TrackSeries::HEARTRATE => [120, null, 130],
            ]),
            TrackSeries::HEARTRATE,
            [TrackSeries::DISTANCE],
            [TrackSeries::CADENCE]
        );

        $this->assertSame([
            120 => 10,
            130 => 10,
        ], $distribution->histogram());
        $this->assertEquals([
            120 => [
                TrackSeries::DISTANCE => 0,
                TrackSeries::CADENCE => 0,
            ],
            130 => [
                TrackSeries::DISTANCE => 0,
                TrackSeries::CADENCE => 0,
            ],
        ], $distribution->data());
    }

    public function testValuesWithDecimalsAreNotMixed(): void
    {
        $distribution = new TrackdataDistribution(
            new TrackSeries([
                TrackSeries::TIME => [10, 20],
                TrackSeries::CADENCE => [80.25, 80.75],
                TrackSeries::HEARTRATE => [120, 130],
            ]),
            TrackSeries::CADENCE,
            [],
            [TrackSeries::HEARTRATE]
        );

        $this->assertEqualsWithDelta([
            '80.25' => [
                TrackSeries::HEARTRATE => 120.0,
            ],
            '80.75' => [
                TrackSeries::HEARTRATE => 130.0,
            ],
        ], $distribution->data(), 0.0001);
    }

    public function testValuesWithoutDurationHaveNoAverage(): void
    {
        $distribution = new TrackdataDistribution(
            new TrackSeries([
                TrackSeries::TIME => [0, 10],
                TrackSeries::HEARTRATE => [120, 130],
                TrackSeries::CADENCE => [80, 90],
            ]),
            TrackSeries::HEARTRATE,
            [],
            [TrackSeries::CADENCE]
        );

        $this->assertEquals([
            120 => [
                TrackSeries::CADENCE => 0,
            ],
            130 => [
                TrackSeries::CADENCE => 90,
            ],
        ], $distribution->data());
    }
}
