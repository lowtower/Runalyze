<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Elevation\Strategy;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Elevation\Strategy\DouglasPeucker;

#[Group('default')]
final class DouglasPeuckerTest extends TestCase
{
    public function testSimpleArray(): void
    {
        $DP = new DouglasPeucker([0, 2, 4, 6, 5, 7, 4, 8, 10, 0], 0);
        $DP->runSmoothing();

        $this->assertEquals([0, 6, 5, 7, 4, 8, 10, 0], $DP->smoothedData());
        $this->assertEquals([0, 3, 4, 5, 6, 7, 8, 9], $DP->smoothingIndices());

        $DP->setEpsilon(1);
        $DP->runSmoothing();

        $this->assertEquals([0, 6, 5, 7, 4, 10, 0], $DP->smoothedData());
        $this->assertEquals([0, 3, 4, 5, 6, 8, 9], $DP->smoothingIndices());

        $DP->setEpsilon(2);
        $DP->runSmoothing();

        $this->assertEquals([0, 6, 7, 4, 10, 0], $DP->smoothedData());
        $this->assertEquals([0, 3, 5, 6, 8, 9], $DP->smoothingIndices());
    }

    public function testComplicatedIndices(): void
    {
        $DP = new DouglasPeucker([0, 2, 4, 6, 15, 27, 25, 18, 13, 58, 95, 94, 91, 100, 105, 127, 15, 125, 67, 65, 0], 10);
        $DP->runSmoothing();

        $this->assertEquals([0, 6, 27, 13, 95, 91, 127, 15, 125, 67, 65, 0], $DP->smoothedData());
        $this->assertEquals([0, 3, 5, 8, 10, 12, 15, 16, 17, 18, 19, 20], $DP->smoothingIndices());
    }

    public function testEmptyProfile(): void
    {
        $strategy = new DouglasPeucker([]);
        $strategy->runSmoothing();

        $this->assertSame([], $strategy->smoothedData());
        $this->assertSame([], $strategy->smoothingIndices());
    }

    public function testSinglePointIsNotDuplicated(): void
    {
        $strategy = new DouglasPeucker([12.5]);
        $strategy->runSmoothing();

        $this->assertSame([12.5], $strategy->smoothedData());
        $this->assertSame([0], $strategy->smoothingIndices());
    }

    public function testNegativeEpsilonDoesNotRecurseIndefinitelyOnFlatProfile(): void
    {
        $strategy = new DouglasPeucker([10, 10, 10], -1);
        $strategy->runSmoothing();

        $this->assertSame([10, 10], $strategy->smoothedData());
        $this->assertSame([0, 2], $strategy->smoothingIndices());
    }

    public function testNumericStringsFromLegacyProfilesAreAccepted(): void
    {
        $strategy = new DouglasPeucker(['100.5', '120.5', '101.5']);
        $strategy->runSmoothing();

        $this->assertSame(['100.5', '120.5', '101.5'], $strategy->smoothedData());
        $this->assertSame([0, 1, 2], $strategy->smoothingIndices());
    }

    public function testMissingValuesAreHandledAsZeroAndKept(): void
    {
        $strategy = new DouglasPeucker([100, null, 100, 100]);
        $strategy->runSmoothing();

        $this->assertSame([100, null, 100, 100], $strategy->smoothedData());
        $this->assertSame([0, 1, 2, 3], $strategy->smoothingIndices());
    }

    public function testEveryPointOfALongProfileCanBeKept(): void
    {
        $elevations = array_map(static fn (int $index): int => $index ** 2, range(0, 2_000));
        $strategy = new DouglasPeucker($elevations);
        $strategy->runSmoothing();

        $this->assertSame($elevations, $strategy->smoothedData());
        $this->assertSame(range(0, 2_000), $strategy->smoothingIndices());
    }
}
