<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Value;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Duration;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\SignedDifference;

#[Group('default')]
final class DurationTest extends TestCase
{
    #[DataProvider('inputs')]
    public function testSecondsAreReadFromNumbersAndStrings(int|float|string $input, float $expectedSeconds): void
    {
        $this->assertEqualsWithDelta($expectedSeconds, new Duration($input)->seconds(), 1e-9);
    }

    /**
     * @return iterable<string, array{int|float|string, float}>
     */
    public static function inputs(): iterable
    {
        yield 'int' => [90, 90.0];
        yield 'float' => [17.23, 17.23];
        yield 'negative' => [-10, -10.0];
        yield 'numeric string' => ['90', 90.0];
        yield 'numeric string with fraction' => ['10.05', 10.05];
        yield 'minutes and seconds' => ['17:21', 1041.0];
        yield 'seconds below ten' => ['0:12', 12.0];
        yield 'comma as decimal separator' => ['3:54,2', 234.2];
        yield 'hours' => ['1:17:21', 4641.0];
        yield 'days' => ['1d 09:13:41,4', 119621.4];
        yield 'leading spaces' => ['   41,4', 41.4];
        yield 'empty string' => ['', 0.0];
        yield 'no number' => ['abc', 0.0];
    }

    #[DataProvider('formattedDurations')]
    public function testShortestFormatIsUsed(int|float|string $input, string $expected): void
    {
        $this->assertSame($expected, new Duration($input)->string());
        $this->assertSame($expected, Duration::format($input));
    }

    /**
     * @return iterable<string, array{int|float|string, string}>
     */
    public static function formattedDurations(): iterable
    {
        yield 'zero' => [0, '0:00'];
        yield 'seconds' => [41, '0:41'];
        yield 'fraction' => ['41,4', '0:41,40'];
        yield 'fraction below a tenth' => [41.05, '0:41,05'];
        yield 'fraction is rounded up to the next minute' => [59.999, '1:00'];
        yield 'floating point error is not shown' => [162 * 0.2 / 0.4, '1:21'];
        yield 'one minute' => [60, '1:00'];
        yield 'minutes' => ['13:41,4', '13:41,40'];
        yield 'one hour' => [3600, '1:00:00'];
        yield 'fractions are hidden from one hour on' => ['3:13:41,4', '3:13:41'];
        yield 'last second of a day' => ['23:59:59', '23:59:59'];
        yield 'one day' => ['24:00:00', '1d 00:00:00'];
        yield 'hours above one day' => ['33:13:41,4', '1d 09:13:41'];
        yield 'more than one year' => [400 * 86400 + 61, '400d 00:01:01'];
        yield 'negative' => [-5, '-0:05'];
        yield 'negative hours' => [-3661, '-1:01:01'];
        yield 'negative but rounded to zero' => [-0.001, '0:00'];
    }

    #[DataProvider('competitionDurations')]
    public function testCompetitionFormatShowsHundredthsBelowOneMinute(float $seconds, string $expected): void
    {
        $this->assertSame($expected, new Duration($seconds)->competitionString());
    }

    /**
     * @return iterable<string, array{float, string}>
     */
    public static function competitionDurations(): iterable
    {
        yield 'zero' => [0.0, '0:00'];
        yield 'with hundredths' => [8.18, '8,18s'];
        yield 'full seconds' => [13.0, '13,00s'];
        yield 'rounded up to one minute' => [59.999, '1:00'];
        yield 'above one minute' => [63.0, '1:03'];
        yield 'above one hour' => [3723.0, '1:02:03'];
    }

    #[DataProvider('hourDurations')]
    public function testHourFormatIsNotLimitedToOneDay(int $seconds, string $expected): void
    {
        $this->assertSame($expected, new Duration($seconds)->hourString());
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function hourDurations(): iterable
    {
        yield 'zero' => [0, '0:00:00'];
        yield 'one day' => [86400, '24:00:00'];
        yield 'more than one day' => [97988, '27:13:08'];
        yield 'negative' => [-3661, '-1:01:01'];
    }

    public function testOnlyAnEmptyDurationIsZero(): void
    {
        $this->assertTrue(new Duration()->isZero());
        $this->assertFalse(new Duration(-10)->isZero());
    }

    #[DataProvider('comparisons')]
    public function testComparison(float $seconds, float $otherSeconds, bool $invert, ?SignedDifference $expected): void
    {
        $this->assertEquals($expected, new Duration($seconds)->compareTo(new Duration($otherSeconds), $invert));
    }

    /**
     * @return iterable<string, array{float, float, bool, ?SignedDifference}>
     */
    public static function comparisons(): iterable
    {
        yield 'larger' => [130.0, 100.0, false, new SignedDifference(true, '+0:30')];
        yield 'smaller' => [100.0, 130.0, false, new SignedDifference(false, '-0:30')];
        yield 'larger, inverted' => [130.0, 100.0, true, new SignedDifference(false, '-0:30')];
        yield 'smaller, inverted' => [100.0, 130.0, true, new SignedDifference(true, '+0:30')];
        yield 'equal' => [100.0, 100.0, false, new SignedDifference(false, '-0:00')];
        yield 'equal, inverted' => [100.0, 100.0, true, new SignedDifference(true, '+0:00')];
        yield 'difference is rounded' => [100.5, 100.0, false, new SignedDifference(true, '+0:01')];
        yield 'zero' => [0.0, 100.0, false, null];
        yield 'compared to zero' => [100.0, 0.0, false, null];
    }
}
