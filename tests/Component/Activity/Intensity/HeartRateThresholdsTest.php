<?php

declare(strict_types=1);

namespace App\Tests\Component\Activity\Intensity;

use App\Component\Activity\Intensity\HeartRateThresholds;
use App\Component\Sport\InternalSport;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class HeartRateThresholdsTest extends TestCase
{
    #[TestWith([InternalSport::Running, 154, 175])]
    #[TestWith([InternalSport::Cycling, 137, 167])]
    public function testThresholdsAreEstimatedFromTheMaximalHeartRateForTheSport(InternalSport $sport, int $first, int $second): void
    {
        $thresholds = HeartRateThresholds::estimatedFor($sport, 188);

        $this->assertSame([$first, $second, 188], [$thresholds?->first, $thresholds?->second, $thresholds?->maximum]);
    }

    public function testThereIsNoEstimateWithoutAMaximalHeartRateOrReferenceValues(): void
    {
        $this->assertNotInstanceOf(HeartRateThresholds::class, HeartRateThresholds::estimatedFor(InternalSport::Running, 0));
        $this->assertNotInstanceOf(HeartRateThresholds::class, HeartRateThresholds::estimatedFor(InternalSport::Swimming, 188));
        $this->assertNotInstanceOf(HeartRateThresholds::class, HeartRateThresholds::estimatedFor(null, 188));
    }
}
