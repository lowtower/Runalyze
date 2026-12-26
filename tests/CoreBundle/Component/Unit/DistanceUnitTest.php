<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Unit\DistanceUnit;

#[Group('default')]
final class DistanceUnitTest extends TestCase
{
    #[DataProvider('conversions')]
    public function testConversion(DistanceUnit $unit, float $valueInBaseUnit, float $valueInThisUnit, string $appendix): void
    {
        $this->assertEqualsWithDelta($valueInThisUnit, $unit->fromBaseUnit($valueInBaseUnit), 0.01);
        $this->assertEqualsWithDelta($valueInBaseUnit, $unit->toBaseUnit($valueInThisUnit), 0.01);
        $this->assertSame($appendix, $unit->getAppendix());
    }

    /**
     * @return iterable<string, array{DistanceUnit, float, float, string}>
     */
    public static function conversions(): iterable
    {
        yield 'kilometer' => [DistanceUnit::Kilometer, 5.0, 5.0, 'km'];
        yield 'meter' => [DistanceUnit::Meter, 1.5, 1500.0, 'm'];
        yield 'miles' => [DistanceUnit::Miles, 42.195, 26.219, 'mi'];
        yield 'feet' => [DistanceUnit::Feet, 1.0, 3280.84, 'ft'];
    }

    public function testOnlyKilometersSuggestDecimals(): void
    {
        $this->assertSame(2, DistanceUnit::Kilometer->getDecimals());
        $this->assertNull(DistanceUnit::Miles->getDecimals());
    }
}
