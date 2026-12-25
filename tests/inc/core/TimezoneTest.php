<?php

declare(strict_types=1);

namespace Runalyze;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\TimezoneChoices;
use Runalyze\Parameter\Application\Timezone as TimezoneEnum;

#[Group('default')]
final class TimezoneTest extends TestCase
{
    public function testGetChoicesReturnsNonEmptyArray(): void
    {
        $this->assertNotEmpty(Timezone::getChoices());
    }

    public function testGetChoicesValuesAreValidEnumIdsAndKeysMatchExpectedLabelFormat(): void
    {
        $choices = Timezone::getChoices();
        $labelPattern = '/^\(UTC[+-]\d{2}:\d{2}\) .+ - \d{1,2}:\d{2} (AM|PM)$/';

        foreach ($choices as $label => $enumId) {
            $this->assertTrue(
                TimezoneEnum::isValidValue($enumId),
                "Expected {$enumId} to be a valid TimezoneEnum value for label \"{$label}\""
            );
            $this->assertMatchesRegularExpression($labelPattern, $label);
        }
    }

    public function testListTimezonesKeysAreValidEnumIds(): void
    {
        foreach (array_keys(Timezone::listTimezones()) as $enumId) {
            $this->assertTrue(TimezoneEnum::isValidValue($enumId));
        }
    }

    public function testLabelsUseOneInstantAcrossOffsetsAndDaylightSavingTransitions(): void
    {
        $before = TimezoneChoices::at(new DateTimeImmutable('2026-03-29T00:59:00Z'));
        $after = TimezoneChoices::at(new DateTimeImmutable('2026-03-29T01:00:00Z'));

        $this->assertSame('(UTC+01:00) Europe/Berlin - 1:59 AM', $before[TimezoneEnum::BERLIN]);
        $this->assertSame('(UTC+02:00) Europe/Berlin - 3:00 AM', $after[TimezoneEnum::BERLIN]);
        $this->assertSame('(UTC+02:00) Europe/Paris - 3:00 AM', $after[TimezoneEnum::PARIS]);
        $this->assertSame('(UTC+00:00) UTC - 1:00 AM', $after[TimezoneEnum::UTC]);
        $this->assertSame('(UTC+05:30) Asia/Kolkata - 6:30 AM', $after[TimezoneEnum::KOLKATA]);
        $this->assertSame('(UTC-04:00) America/NewYork - 9:00 PM', $after[TimezoneEnum::NEW_YORK]);
    }
}
