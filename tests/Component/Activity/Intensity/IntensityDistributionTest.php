<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\Intensity;

use App\Component\Activity\Intensity\IntensityDistribution;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class IntensityDistributionTest extends TestCase
{
    public function testThresholdsBelongToTheHigherZone(): void
    {
        $distribution = IntensityDistribution::fromHistogram([
            139 => 1,
            140 => 10,
            159 => 20,
            160 => 100,
            161 => 200,
        ], 140, 160);

        $this->assertEquals(new IntensityDistribution(1, 30, 300), $distribution);
        $this->assertSame(331, $distribution->total());
    }

    public function testAddsTheTimeOfEachZone(): void
    {
        $this->assertEquals(new IntensityDistribution(11, 22, 33), new IntensityDistribution(1, 2, 3)->plus(new IntensityDistribution(10, 20, 30)));
    }

    public function testSharesOfAnEmptyDistributionAreZero(): void
    {
        $this->assertSame([0.8, 0.05, 0.15], new IntensityDistribution(80, 5, 15)->shares());
        $this->assertSame([0.0, 0.0, 0.0], array_map(floatval(...), new IntensityDistribution()->shares()));
    }

    #[TestWith([80, 5, 15, 2.38], 'polarized')]
    #[TestWith([75, 20, 5, 1.27], 'pyramidal')]
    #[TestWith([80, 0, 20, 3.2], 'no time in the second zone')]
    #[TestWith([80, 20, 0, 0.0], 'no time in the third zone')]
    #[TestWith([30, 30, 40, null], 'more time in the third than in the first zone')]
    #[TestWith([0, 0, 0, null], 'no time at all')]
    public function testPolarizationIndex(int $low, int $moderate, int $high, ?float $expected): void
    {
        $index = new IntensityDistribution($low, $moderate, $high)->polarizationIndex();

        $this->assertSame($expected, $index === null ? null : round($index, 2));
    }
}
