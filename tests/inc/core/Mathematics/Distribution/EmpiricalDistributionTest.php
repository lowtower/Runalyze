<?php

declare(strict_types=1);

namespace Runalyze\Tests\Mathematics\Distribution;

use Runalyze\Mathematics\Distribution\EmpiricalDistribution;

final class EmpiricalDistributionTest extends \PHPUnit\Framework\TestCase
{
    public function testSimpleArray(): void
    {
        $dist = new EmpiricalDistribution([10, 15, 15, 20]);

        $this->assertEquals([
            10 => 1,
            15 => 2,
            20 => 1,
        ], $dist->histogram());
    }

    public function testDistributionCanBeCreatedFromHistogram(): void
    {
        $dist = EmpiricalDistribution::fromHistogram([
            10 => 5,
            20 => 3,
        ]);

        $this->assertSame([
            10 => 5,
            20 => 3,
        ], $dist->histogram());
    }

    public function testEmptyArrayResultsInEmptyHistogram(): void
    {
        $dist = new EmpiricalDistribution([]);

        $this->assertSame([], $dist->histogram());
    }

    public function testFractionalValuesAreCountedAndMissingValuesAreIgnored(): void
    {
        $distribution = new EmpiricalDistribution([7.5, null, 7.5, '8']);

        $this->assertSame([
            '7.5' => 2,
            8 => 1,
        ], $distribution->histogram());
    }
}
