<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Elevation\Strategy;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Elevation\Strategy\Threshold;

#[Group('default')]
final class ThresholdTest extends TestCase
{
    public function testSimpleArray(): void
    {
        $DP = new Threshold([0, 2, 4, 6, 5, 7, 4, 8, 10, 0], 0);
        $DP->runSmoothing();

        $this->assertEquals([0, 6, 5, 7, 4, 10, 0], $DP->smoothedData());
        $this->assertEquals([0, 3, 4, 5, 6, 8, 9], $DP->smoothingIndices());

        $DP->setEpsilon(1);
        $DP->runSmoothing();

        $this->assertEquals([0, 6, 4, 10, 0], $DP->smoothedData());
        $this->assertEquals([0, 3, 6, 8, 9], $DP->smoothingIndices());

        $DP->setEpsilon(2);
        $DP->runSmoothing();

        $this->assertEquals([0, 6, 10, 0], $DP->smoothedData());
        $this->assertEquals([0, 3, 8, 9], $DP->smoothingIndices());
    }

    public function testEmptyProfile(): void
    {
        $strategy = new Threshold([]);
        $strategy->runSmoothing();

        $this->assertSame([], $strategy->smoothedData());
        $this->assertSame([], $strategy->smoothingIndices());
    }

    public function testSinglePointIsNotDuplicated(): void
    {
        $strategy = new Threshold([12.5]);
        $strategy->runSmoothing();

        $this->assertSame([12.5], $strategy->smoothedData());
        $this->assertSame([0], $strategy->smoothingIndices());
    }
}
