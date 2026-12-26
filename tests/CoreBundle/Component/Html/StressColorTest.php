<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Html;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Html\StressColor;

#[Group('default')]
final class StressColorTest extends TestCase
{
    #[TestWith([-10.0, '#c8c8c8'])]
    #[TestWith([0.0, '#c8c8c8'])]
    #[TestWith([25.0, '#c89696'])]
    #[TestWith([50.9, '#c86464'])]
    #[TestWith([75.0, '#c83232'])]
    #[TestWith([97.0, '#c80606'])]
    #[TestWith([100.0, '#c80000'])]
    #[TestWith([150.0, '#c80000'])]
    public function testColorGetsRedderWithMoreStress(float $stress, string $color): void
    {
        $this->assertSame($color, StressColor::forValue($stress));
    }
}
