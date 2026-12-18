<?php

declare(strict_types=1);

namespace Runalyze\Tests\Metrics\Weight\Unit;

use PHPUnit\Framework\Attributes\Group;
use Runalyze\Metrics\Weight\Unit\Pounds;

#[Group('default')]
final class PoundsTest extends \PHPUnit\Framework\TestCase
{
    public function testSomeEasyValues(): void
    {
        $unit = new Pounds();

        $this->assertEqualsWithDelta(165.3, $unit->fromBaseUnit(75), 0.1);
        $this->assertEqualsWithDelta(75, $unit->toBaseUnit(165.3), 0.1);

        $this->assertEqualsWithDelta(10, $unit->fromBaseUnit(4.54), 0.1);
        $this->assertEqualsWithDelta(4.54, $unit->toBaseUnit(10), 0.1);

        $this->assertEqualsWithDelta(22.04, $unit->fromBaseUnit(10), 0.1);
        $this->assertEqualsWithDelta(10, $unit->toBaseUnit(22.04), 0.1);
    }

    public function testFractionalWeightRoundTripWithoutDisplayRounding(): void
    {
        $unit = new Pounds();

        $this->assertEqualsWithDelta(166.448961, $unit->fromBaseUnit(75.5), 0.000000001);
        $this->assertEqualsWithDelta(75.5, $unit->toBaseUnit($unit->fromBaseUnit(75.5)), 0.000000001);
    }
}
