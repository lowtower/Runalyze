<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\StoredSettings;

#[Group('default')]
final class StoredSettingsTest extends TestCase
{
    /**
     * @param array<string, string> $expected
     */
    #[DataProvider('storedNumbers')]
    public function testOnlyValidNumbersAreUsed(string $name, string $stored, array $expected): void
    {
        $this->assertSame($expected, StoredSettings::withValidNumbers([
            $name => $stored,
        ]));
    }

    /**
     * @return iterable<string, array{string, string, array<string, string>}>
     */
    public static function storedNumbers(): iterable
    {
        yield 'valid' => ['trimp.CTL_DAYS', '42', [
            'trimp.CTL_DAYS' => '42',
        ]];
        yield 'negative' => ['trimp.CTL_DAYS', '-1', []];
        yield 'zero days' => ['basic-endurance.BE_DAYS_FOR_LONGJOGS', '0', []];
        yield 'text' => ['basic-endurance.BE_DAYS_FOR_WEEK_KM_MIN', 'abc', []];
        yield 'empty' => ['basic-endurance.BE_DAYS_FOR_WEEK_KM_MIN', '', []];
        yield 'too many days' => ['vo2max.VO2MAX_DAYS', '99999999999999999999', [
            'vo2max.VO2MAX_DAYS' => '36500',
        ]];
        yield 'too many decimals' => ['activity-view.TRAINING_DECIMALS', '999999999', [
            'activity-view.TRAINING_DECIMALS' => '3',
        ]];
        yield 'negative correction' => ['vo2max.VO2MAX_CORRECTION_NEGATIVE_ELEVATION', '-1', [
            'vo2max.VO2MAX_CORRECTION_NEGATIVE_ELEVATION' => '-1',
        ]];
        yield 'other setting' => ['general.PLZ', 'abc', [
            'general.PLZ' => 'abc',
        ]];
    }
}
