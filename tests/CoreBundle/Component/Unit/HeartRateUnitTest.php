<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Unit\HeartRateUnit;

#[Group('default')]
final class HeartRateUnitTest extends TestCase
{
    #[DataProvider('conversions')]
    public function testConversion(HeartRateUnit $unit, float $beatsPerMinute, float $value, string $appendix, bool $isPercentage): void
    {
        $this->assertEqualsWithDelta($value, $unit->fromBaseUnit($beatsPerMinute), 0.0001);
        $this->assertEqualsWithDelta($beatsPerMinute, $unit->toBaseUnit($value), 0.0001);
        $this->assertSame($appendix, $unit->getAppendix());
        $this->assertSame($isPercentage, $unit->isPercentage());
    }

    /**
     * @return iterable<string, array{HeartRateUnit, float, float, string, bool}>
     */
    public static function conversions(): iterable
    {
        yield 'beats per minute' => [HeartRateUnit::beatsPerMinute(), 150.0, 150.0, 'bpm', false];
        yield 'percent of the maximum' => [HeartRateUnit::percentMaximum(200), 150.0, 0.75, '%HRmax', true];
        yield 'percent of the reserve' => [HeartRateUnit::percentReserve(180, 60), 150.0, 0.75, '%HRreserve', true];
        yield 'resting heart rate' => [HeartRateUnit::percentReserve(180, 60), 60.0, 0.0, '%HRreserve', true];
    }

    public function testMissingReserveResultsInZeroPercent(): void
    {
        $this->assertSame(0.0, HeartRateUnit::percentReserve(60, 60)->fromBaseUnit(150.0));
    }
}
