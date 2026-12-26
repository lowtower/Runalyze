<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Tool;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Tool\RunningDynamics;

#[Group('default')]
final class RunningDynamicsTest extends TestCase
{
    public function testStrideLengthOfEachPoint(): void
    {
        $this->assertEquals([100, 90, 120, 200, 100], RunningDynamics::strideLengths(
            [30, 60, 90, 120, 150],
            [0.09, 0.18, 0.30, 0.48, 0.55],
            [90, 100, 100, 90, 70]
        ));
    }

    public function testStrideLengthIsZeroWithoutDurationOrCadence(): void
    {
        $this->assertEquals([100, 0, 0, 0], RunningDynamics::strideLengths(
            [60, 60, 120, 180],
            [0.18, 0.30, 0.48, 0.66],
            [90, 90, 0, null]
        ));
    }

    public function testVerticalRatioOfEachPoint(): void
    {
        $this->assertEquals([73, 67, 60, 67, 80], RunningDynamics::verticalRatios(
            [73, 80, 90, 100, 120],
            [100, 120, 150, 150, 150]
        ));
    }

    public function testVerticalRatioIsMissingWithoutOscillationOrStrideLength(): void
    {
        $this->assertEquals([50, null, null], RunningDynamics::verticalRatios([50, null, 100], [100, 100, 0]));
    }
}
