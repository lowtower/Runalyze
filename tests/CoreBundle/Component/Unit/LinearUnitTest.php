<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Unit\LinearUnit;

#[Group('default')]
final class LinearUnitTest extends TestCase
{
    public function testValuesAreNotConvertedByDefault(): void
    {
        $unit = new LinearUnit('ms');

        $this->assertSame('ms', $unit->getAppendix());
        $this->assertSame(42.0, $unit->fromBaseUnit(42.0));
        $this->assertSame(42.0, $unit->toBaseUnit(42.0));
        $this->assertNull($unit->getDecimals());
    }

    public function testFactorAndOffset(): void
    {
        $unit = new LinearUnit(factor: 10.0, decimals: 1, offset: -100.0);

        $this->assertSame('', $unit->getAppendix());
        $this->assertSame(-50.0, $unit->fromBaseUnit(5.0));
        $this->assertSame(5.0, $unit->toBaseUnit(-50.0));
        $this->assertSame(1, $unit->getDecimals());
    }
}
