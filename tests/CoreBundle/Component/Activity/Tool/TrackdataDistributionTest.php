<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Tool;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Tool\TrackdataDistribution;
use Runalyze\Model\Trackdata;

#[Group('default')]
final class TrackdataDistributionTest extends TestCase
{
    public function testSimpleArray(): void
    {
        $Dist = new TrackdataDistribution(
            new Trackdata\Entity([
                Trackdata\Entity::TIME => [30, 60, 90, 120, 150, 180, 210, 240, 270, 300],
                Trackdata\Entity::HEARTRATE => [120, 120, 150, 150, 150, 180, 150, 180, 150, 120],
                Trackdata\Entity::DISTANCE => [0.1, 0.2, 0.35, 0.50, 0.65, 0.85, 1.0, 1.2, 1.35, 1.45],
                Trackdata\Entity::CADENCE => [80, 84, 85, 90, 95, 100, 95, 100, 95, 85],
                Trackdata\Entity::GROUNDCONTACT => [200, 185, 170, 160, 150, 120, 200, 120, 200, 200],
            ]),
            Trackdata\Entity::HEARTRATE,
            [Trackdata\Entity::DISTANCE],
            [Trackdata\Entity::CADENCE, Trackdata\Entity::GROUNDCONTACT]
        );

        $this->assertEquals([
            120 => 90,
            150 => 150,
            180 => 60,
        ], $Dist->histogram());

        $this->assertEqualsWithDelta([
            120 => [
                Trackdata\Entity::DISTANCE => 0.3,
                Trackdata\Entity::CADENCE => 83,
                Trackdata\Entity::GROUNDCONTACT => 195,
            ],
            150 => [
                Trackdata\Entity::DISTANCE => 0.75,
                Trackdata\Entity::CADENCE => 92,
                Trackdata\Entity::GROUNDCONTACT => 176,
            ],
            180 => [
                Trackdata\Entity::DISTANCE => 0.4,
                Trackdata\Entity::CADENCE => 100,
                Trackdata\Entity::GROUNDCONTACT => 120,
            ],
        ], $Dist->data(), 0.0001);
    }

    public function testMissingValuesAndSeriesAreIgnored(): void
    {
        $distribution = new TrackdataDistribution(
            new Trackdata\Entity([
                Trackdata\Entity::TIME => [10, 20, 30],
                Trackdata\Entity::HEARTRATE => [120, null, 130],
            ]),
            Trackdata\Entity::HEARTRATE,
            [Trackdata\Entity::DISTANCE],
            [Trackdata\Entity::CADENCE]
        );

        $this->assertSame([
            120 => 10,
            130 => 10,
        ], $distribution->histogram());
        $this->assertEquals([
            120 => [
                Trackdata\Entity::DISTANCE => 0,
                Trackdata\Entity::CADENCE => 0,
            ],
            130 => [
                Trackdata\Entity::DISTANCE => 0,
                Trackdata\Entity::CADENCE => 0,
            ],
        ], $distribution->data());
    }

    public function testValuesWithDecimalsAreNotMixed(): void
    {
        $distribution = new TrackdataDistribution(
            new Trackdata\Entity([
                Trackdata\Entity::TIME => [10, 20],
                Trackdata\Entity::CADENCE => [80.25, 80.75],
                Trackdata\Entity::HEARTRATE => [120, 130],
            ]),
            Trackdata\Entity::CADENCE,
            [],
            [Trackdata\Entity::HEARTRATE]
        );

        $this->assertEqualsWithDelta([
            '80.25' => [
                Trackdata\Entity::HEARTRATE => 120.0,
            ],
            '80.75' => [
                Trackdata\Entity::HEARTRATE => 130.0,
            ],
        ], $distribution->data(), 0.0001);
    }

    public function testValuesWithoutDurationHaveNoAverage(): void
    {
        $distribution = new TrackdataDistribution(
            new Trackdata\Entity([
                Trackdata\Entity::TIME => [0, 10],
                Trackdata\Entity::HEARTRATE => [120, 130],
                Trackdata\Entity::CADENCE => [80, 90],
            ]),
            Trackdata\Entity::HEARTRATE,
            [],
            [Trackdata\Entity::CADENCE]
        );

        $this->assertEquals([
            120 => [
                Trackdata\Entity::CADENCE => 0,
            ],
            130 => [
                Trackdata\Entity::CADENCE => 90,
            ],
        ], $distribution->data());
    }
}
