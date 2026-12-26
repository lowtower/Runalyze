<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Unit\TemperatureUnit;

#[Group('default')]
final class TemperatureUnitTest extends TestCase
{
    #[DataProvider('conversions')]
    public function testConversion(TemperatureUnit $unit, float $valueInBaseUnit, float $valueInThisUnit, string $appendix): void
    {
        $this->assertEqualsWithDelta($valueInThisUnit, $unit->fromBaseUnit($valueInBaseUnit), 0.01);
        $this->assertEqualsWithDelta($valueInBaseUnit, $unit->toBaseUnit($valueInThisUnit), 0.01);
        $this->assertSame($appendix, $unit->getAppendix());
    }

    /**
     * @return iterable<string, array{TemperatureUnit, float, float, string}>
     */
    public static function conversions(): iterable
    {
        yield 'celsius' => [TemperatureUnit::Celsius, -5.0, -5.0, '°C'];
        yield 'freezing point' => [TemperatureUnit::Fahrenheit, 0.0, 32.0, '°F'];
        yield 'below zero' => [TemperatureUnit::Fahrenheit, -40.0, -40.0, '°F'];
        yield 'boiling point' => [TemperatureUnit::Fahrenheit, 100.0, 212.0, '°F'];
    }
}
