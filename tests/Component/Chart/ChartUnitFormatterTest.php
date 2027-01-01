<?php

declare(strict_types=1);

namespace App\Tests\Component\Chart;

use App\Component\Chart\ChartUnitFormatter;
use App\Component\Unit\DistanceUnit;
use App\Component\Unit\LinearUnit;
use App\Component\Unit\PaceUnit;
use App\Component\Unit\UnitInterface;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class ChartUnitFormatterTest extends TestCase
{
    public function testFormatsConvertedPaceInSeconds(): void
    {
        $this->assertSame([
            'kind' => 'pace-seconds',
            'unit' => 'min/km',
        ], ChartUnitFormatter::forConvertedValue(PaceUnit::SecondsPerKilometer));
    }

    public function testKeepsDecimalPrecisionOfConvertedUnit(): void
    {
        $this->assertSame([
            'kind' => 'number',
            'unit' => 'h',
            'decimals' => 1,
        ], ChartUnitFormatter::forConvertedValue(new LinearUnit('h', 1 / 3600, 1)));
    }

    public function testUsesDefaultPrecisionForPlainUnit(): void
    {
        $this->assertSame([
            'kind' => 'number',
            'unit' => 'bpm',
        ], ChartUnitFormatter::forConvertedValue(new LinearUnit('bpm')));
    }

    /**
     * @return iterable<string, array{UnitInterface, string, float}>
     */
    public static function baseUnits(): iterable
    {
        yield 'kilometres' => [DistanceUnit::Kilometer, 'factor', 1.0];
        yield 'miles' => [DistanceUnit::Miles, 'factor', 0.621371192];
        yield 'metres' => [DistanceUnit::Meter, 'factor', 1000.0];
        yield 'feet' => [DistanceUnit::Feet, 'factor', 3280.84];
        yield 'running pace' => [PaceUnit::SecondsPerKilometer, 'factor', 1.0];
        yield 'imperial pace' => [PaceUnit::SecondsPerMile, 'factor', 1.0 / 0.621371192];
        yield 'cycling speed' => [PaceUnit::KilometerPerHour, 'dividend', 3600.0];
    }

    #[DataProvider('baseUnits')]
    public function testDescribesBaseUnitConversion(UnitInterface $unit, string $conversion, float $multiplier): void
    {
        $this->assertSame([
            ...ChartUnitFormatter::forConvertedValue($unit),
            'conversion' => $conversion,
            'multiplier' => $multiplier,
        ], ChartUnitFormatter::forBaseValue($unit));
    }

    public function testRejectsUnsupportedBaseUnit(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ChartUnitFormatter::forBaseValue(new LinearUnit('bpm'));
    }
}
