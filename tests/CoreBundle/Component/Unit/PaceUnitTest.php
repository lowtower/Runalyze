<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;

#[Group('default')]
final class PaceUnitTest extends TestCase
{
    #[DataProvider('conversions')]
    public function testConversion(PaceUnit $unit, float $secondsPerKilometer, float $value): void
    {
        $this->assertEqualsWithDelta($value, $unit->fromBaseUnit($secondsPerKilometer), 0.001);
        $this->assertEqualsWithDelta($secondsPerKilometer, $unit->toBaseUnit($value), 0.01);
    }

    /**
     * @return iterable<string, array{PaceUnit, float, float}>
     */
    public static function conversions(): iterable
    {
        yield 'min/km' => [PaceUnit::SecondsPerKilometer, 300.0, 300.0];
        yield 'min/mi' => [PaceUnit::SecondsPerMile, 300.0, 482.803];
        yield 'min/500m' => [PaceUnit::SecondsPer500m, 300.0, 150.0];
        yield 'min/500y' => [PaceUnit::SecondsPer500y, 300.0, 137.16];
        yield 'min/100m' => [PaceUnit::SecondsPer100m, 300.0, 30.0];
        yield 'min/100y' => [PaceUnit::SecondsPer100y, 300.0, 27.432];
        yield 'km/h' => [PaceUnit::KilometerPerHour, 300.0, 12.0];
        yield 'mph' => [PaceUnit::MilesPerHour, 300.0, 7.456454304];
        yield 'm/s' => [PaceUnit::MeterPerSecond, 250.0, 4.0];
    }

    #[DataProvider('descriptions')]
    public function testDescription(int $storedValue, string $appendix, string $label, bool $isTimeFormat, ?int $decimals): void
    {
        $unit = PaceUnit::from($storedValue);

        $this->assertSame($appendix, $unit->getAppendix());
        $this->assertSame($label, $unit->getLabel());
        $this->assertSame($isTimeFormat, $unit->isTimeFormat());
        $this->assertSame($decimals, $unit->getDecimals());
    }

    /**
     * @return iterable<string, array{int, string, string, bool, ?int}>
     */
    public static function descriptions(): iterable
    {
        yield 'min/km' => [0, '/km', 'min/km', true, null];
        yield 'min/mi' => [1, '/mi', 'min/mi', true, null];
        yield 'min/500m' => [2, '/500m', 'min/500m', true, null];
        yield 'min/500y' => [3, '/500y', 'min/500y', true, null];
        yield 'min/100m' => [4, '/100m', 'min/100m', true, null];
        yield 'min/100y' => [5, '/100y', 'min/100y', true, null];
        yield 'km/h' => [6, 'km/h', 'km/h', false, 1];
        yield 'mph' => [7, 'mph', 'mph', false, 1];
        yield 'm/s' => [8, 'm/s', 'm/s', false, 1];
    }

    public function testMissingPaceHasNoSpeed(): void
    {
        $this->assertSame(0.0, PaceUnit::KilometerPerHour->fromBaseUnit(0.0));
        $this->assertSame(0.0, PaceUnit::KilometerPerHour->toBaseUnit(0.0));
    }
}
