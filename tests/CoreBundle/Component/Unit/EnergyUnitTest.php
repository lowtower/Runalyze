<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Unit\EnergyUnit;

#[Group('default')]
final class EnergyUnitTest extends TestCase
{
    #[DataProvider('conversions')]
    public function testConversion(EnergyUnit $unit, float $valueInBaseUnit, float $valueInThisUnit, string $appendix): void
    {
        $this->assertEqualsWithDelta($valueInThisUnit, $unit->fromBaseUnit($valueInBaseUnit), 0.01);
        $this->assertEqualsWithDelta($valueInBaseUnit, $unit->toBaseUnit($valueInThisUnit), 0.01);
        $this->assertSame($appendix, $unit->getAppendix());
    }

    /**
     * @return iterable<string, array{EnergyUnit, float, float, string}>
     */
    public static function conversions(): iterable
    {
        yield 'kilocalories' => [EnergyUnit::Kilocalories, 100.0, 100.0, 'kcal'];
        yield 'kilojoules' => [EnergyUnit::Kilojoules, 100.0, 418.68, 'kJ'];
    }
}
