<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Unit\WeightUnit;

#[Group('default')]
final class WeightUnitTest extends TestCase
{
    #[DataProvider('conversions')]
    public function testConversion(WeightUnit $unit, float $valueInBaseUnit, float $valueInThisUnit, string $appendix): void
    {
        $this->assertEqualsWithDelta($valueInThisUnit, $unit->fromBaseUnit($valueInBaseUnit), 0.01);
        $this->assertEqualsWithDelta($valueInBaseUnit, $unit->toBaseUnit($valueInThisUnit), 0.01);
        $this->assertSame($appendix, $unit->getAppendix());
    }

    /**
     * @return iterable<string, array{WeightUnit, float, float, string}>
     */
    public static function conversions(): iterable
    {
        yield 'kilogram' => [WeightUnit::Kilogram, 75.0, 75.0, 'kg'];
        yield 'pounds' => [WeightUnit::Pounds, 75.0, 165.347, 'lbs'];
        yield 'stones' => [WeightUnit::Stones, 75.0, 11.8105, 'st'];
    }
}
