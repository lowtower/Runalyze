<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Chart;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Chart\ChartUnitFormatter;
use Runalyze\Metrics\Common\Unit\Simple;
use Runalyze\Metrics\Common\UnitInterface;
use Runalyze\Metrics\Distance\Unit\Feet;
use Runalyze\Metrics\Distance\Unit\Kilometer;
use Runalyze\Metrics\Distance\Unit\Meter;
use Runalyze\Metrics\Distance\Unit\Miles;
use Runalyze\Metrics\Time\Unit\Hours;
use Runalyze\Metrics\Velocity\Unit\KilometerPerHour;
use Runalyze\Metrics\Velocity\Unit\SecondsPerKilometer;
use Runalyze\Metrics\Velocity\Unit\SecondsPerMile;

#[Group('default')]
final class ChartUnitFormatterTest extends TestCase
{
    public function testFormatsConvertedPaceInSeconds(): void
    {
        $this->assertSame([
            'kind' => 'pace-seconds',
            'unit' => '/km',
        ], ChartUnitFormatter::forConvertedValue(new SecondsPerKilometer()));
    }

    public function testKeepsDecimalPrecisionOfConvertedUnit(): void
    {
        $this->assertSame([
            'kind' => 'number',
            'unit' => 'h',
            'decimals' => 1,
        ], ChartUnitFormatter::forConvertedValue(new Hours()));
    }

    public function testUsesDefaultPrecisionForPlainUnit(): void
    {
        $this->assertSame([
            'kind' => 'number',
            'unit' => 'bpm',
        ], ChartUnitFormatter::forConvertedValue(new Simple('bpm')));
    }

    /**
     * @return iterable<string, array{UnitInterface, string, float}>
     */
    public static function baseUnits(): iterable
    {
        yield 'kilometres' => [new Kilometer(), 'factor', 1.0];
        yield 'miles' => [new Miles(), 'factor', 0.621371192];
        yield 'metres' => [new Meter(), 'factor', 1000.0];
        yield 'feet' => [new Feet(), 'factor', 3280.84];
        yield 'running pace' => [new SecondsPerKilometer(), 'factor', 1.0];
        yield 'imperial pace' => [new SecondsPerMile(), 'factor', 1.0 / 0.621371192];
        yield 'cycling speed' => [new KilometerPerHour(), 'dividend', 3600.0];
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

        ChartUnitFormatter::forBaseValue(new Simple('bpm'));
    }
}
