<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Elevation\Strategy;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Elevation\Strategy\ReumannWitkam;

#[Group('default')]
final class ReumannWitkamTest extends TestCase
{
    public function testShortProfilesArePreserved(): void
    {
        foreach ([[], [12.5], [12.5, 14]] as $profile) {
            $strategy = new ReumannWitkam($profile, 2.0);
            $strategy->runSmoothing();

            $this->assertSame($profile, $strategy->smoothedData());
            $this->assertSame(array_keys($profile), $strategy->smoothingIndices());
        }
    }

    public function testStraightSlopeKeepsOnlyEndpoints(): void
    {
        $strategy = new ReumannWitkam([0, 10, 20, 30, 40], 1.0);
        $strategy->runSmoothing();

        $this->assertSame([0, 40], $strategy->smoothedData());
        $this->assertSame([0, 4], $strategy->smoothingIndices());
    }

    public function testCorridorMovesAtLastPointInside(): void
    {
        $strategy = new ReumannWitkam([0, 0, 1, 0, 10, 20, 30, 25], 2.0);
        $strategy->runSmoothing();

        $this->assertSame([0, 0, 30, 25], $strategy->smoothedData());
        $this->assertSame([0, 3, 6, 7], $strategy->smoothingIndices());
    }

    public function testPointExactlyOnToleranceBoundaryStaysInside(): void
    {
        $strategy = new ReumannWitkam([0, 0, 2, 0], 2.0);
        $strategy->runSmoothing();

        $this->assertSame([0, 0], $strategy->smoothedData());
        $this->assertSame([0, 3], $strategy->smoothingIndices());

        $strategy->setEpsilon(1.0);
        $strategy->runSmoothing();

        $this->assertSame([0, 0, 2, 0], $strategy->smoothedData());
        $this->assertSame([0, 1, 2, 3], $strategy->smoothingIndices());
    }

    public function testNegativeToleranceIsTreatedAsZero(): void
    {
        $strategy = new ReumannWitkam([5, 5, 5, 5], -1.0);
        $strategy->runSmoothing();

        $this->assertSame([5, 5], $strategy->smoothedData());
        $this->assertSame([0, 3], $strategy->smoothingIndices());
    }

    public function testLegacyNumericStringsAndNullArePreserved(): void
    {
        $strategy = new ReumannWitkam(['10.5', null, '10.5'], 1.0);
        $strategy->runSmoothing();

        $this->assertSame(['10.5', null, '10.5'], $strategy->smoothedData());
        $this->assertSame([0, 1, 2], $strategy->smoothingIndices());
    }

    public function testRepeatedSmoothingDoesNotDuplicateIndices(): void
    {
        $strategy = new ReumannWitkam([0, 0, 10, 20], 1.0);
        $strategy->runSmoothing();
        $strategy->runSmoothing();

        $this->assertSame([0, 0, 20], $strategy->smoothedData());
        $this->assertSame([0, 1, 3], $strategy->smoothingIndices());
    }
}
