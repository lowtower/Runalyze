<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Activity\Laps;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Activity\Laps\LapIntensity;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class LapIntensityTest extends TestCase
{
    #[DataProvider('fitValues')]
    public function testValuesOfFitFiles(int $value, string $storedValue, string $label): void
    {
        $intensity = LapIntensity::tryFromFit($value);

        $this->assertInstanceOf(LapIntensity::class, $intensity);
        $this->assertSame($storedValue, $intensity->value);
        $this->assertSame($label, $intensity->trans(new FakeTranslator()));
    }

    /**
     * @return iterable<string, array{int, string, string}>
     */
    public static function fitValues(): iterable
    {
        yield 'active' => [0, '', 'Active'];
        yield 'rest' => [1, 'R', 'Rest'];
        yield 'warmup' => [2, 'W', 'Warmup'];
        yield 'cooldown' => [3, 'C', 'Cooldown'];
        yield 'recovery' => [4, 'Y', 'Recovery'];
        yield 'interval' => [5, 'I', 'Interval'];
        yield 'other' => [6, 'O', 'Other'];
    }

    #[DataProvider('unknownFitValues')]
    public function testUnknownValuesOfFitFilesAreIgnored(int $value): void
    {
        $this->assertNull(LapIntensity::tryFromFit($value));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function unknownFitValues(): iterable
    {
        yield 'negative' => [-1];
        yield 'above the known values' => [7];
        yield 'invalid marker' => [255];
    }
}
