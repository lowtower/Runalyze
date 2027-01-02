<?php

declare(strict_types=1);

namespace App\Tests\Component\Html;

use App\Component\Html\TrafficLightColor;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class TrafficLightColorTest extends TestCase
{
    #[TestWith([-10.0, 'warning', 0, 'success'])]
    #[TestWith([0.0, 'warning', 0, 'success'])]
    #[TestWith([25.0, 'warning', 50, 'success'])]
    #[TestWith([50.0, 'warning', 100, 'success'])]
    #[TestWith([75.0, 'error', 50, 'warning'])]
    #[TestWith([100.0, 'error', 100, 'warning'])]
    #[TestWith([150.0, 'error', 100, 'warning'])]
    public function testColorGoesFromGreenOverYellowToRed(float $value, string $color, int $share, string $base): void
    {
        $this->assertSame('color-mix(in oklab, var(--color-' . $color . ') ' . $share . '%, var(--color-' . $base . '))', TrafficLightColor::forValue($value));
    }
}
