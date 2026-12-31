<?php

declare(strict_types=1);

namespace App\Tests\Component\Html;

use App\Component\Html\StressColor;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class StressColorTest extends TestCase
{
    #[TestWith([-10.0, '#646464'])]
    #[TestWith([0.0, '#646464'])]
    #[TestWith([25.0, '#7d4b4b'])]
    #[TestWith([50.9, '#973131'])]
    #[TestWith([75.0, '#af1919'])]
    #[TestWith([97.0, '#c50303'])]
    #[TestWith([100.0, '#c80000'])]
    #[TestWith([150.0, '#c80000'])]
    public function testColorGetsRedderWithMoreStress(float $stress, string $color): void
    {
        $this->assertSame($color, StressColor::forValue($stress));
    }
}
