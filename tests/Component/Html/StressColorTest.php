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
    #[TestWith([-10.0, 0])]
    #[TestWith([0.0, 0])]
    #[TestWith([25.0, 25])]
    #[TestWith([50.9, 51])]
    #[TestWith([100.0, 100])]
    #[TestWith([150.0, 100])]
    public function testColorGetsRedderWithMoreStress(float $stress, int $share): void
    {
        $this->assertSame('color-mix(in oklab, var(--color-error) ' . $share . '%, var(--color-muted))', StressColor::forValue($stress));
    }
}
