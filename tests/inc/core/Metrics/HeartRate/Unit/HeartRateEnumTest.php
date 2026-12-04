<?php

declare(strict_types=1);

namespace Runalyze\Tests\Metrics\HeartRate\Unit;

use Runalyze\Metrics\HeartRate\Unit\BeatsPerMinute;
use Runalyze\Metrics\HeartRate\Unit\HeartRateEnum;
use Runalyze\Metrics\HeartRate\Unit\PercentMaximum;
use Runalyze\Metrics\HeartRate\Unit\PercentReserve;

final class HeartRateEnumTest extends \PHPUnit\Framework\TestCase
{
    public function testThatAllUnitsCanBeConstructed(): void
    {
        $expected = [
            HeartRateEnum::BEATS_PER_MINUTE => BeatsPerMinute::class,
            HeartRateEnum::PERCENT_MAXIMUM => PercentMaximum::class,
            HeartRateEnum::PERCENT_RESERVE => PercentReserve::class,
        ];
        $actual = [];

        foreach (HeartRateEnum::getEnum() as $unit) {
            $actual[$unit] = HeartRateEnum::get($unit, 200, 60)::class;
        }

        $this->assertEquals($expected, $actual);
    }

    public function testThatUnknownUnitCantBeConstructed(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        HeartRateEnum::get(42, 200, 60);
    }
}
