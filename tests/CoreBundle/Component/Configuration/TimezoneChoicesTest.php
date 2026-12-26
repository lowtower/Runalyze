<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Account\TimezoneIds;
use Runalyze\Bundle\CoreBundle\Component\Configuration\TimezoneChoices;

#[Group('default')]
final class TimezoneChoicesTest extends TestCase
{
    public function testEveryTimezoneHasALabel(): void
    {
        $choices = TimezoneChoices::at(new DateTimeImmutable('2026-03-29T00:59:00Z'));

        $this->assertEqualsCanonicalizing(array_keys(TimezoneIds::NAMES), array_keys($choices));
        $this->assertContainsOnlyString($choices);

        foreach ($choices as $label) {
            $this->assertMatchesRegularExpression('/^\(UTC[+-]\d{2}:\d{2}\) .+ - \d{1,2}:\d{2} (AM|PM)$/', $label);
        }
    }

    public function testLabelsUseOneInstantAcrossOffsetsAndDaylightSavingTransitions(): void
    {
        $before = TimezoneChoices::at(new DateTimeImmutable('2026-03-29T00:59:00Z'));
        $after = TimezoneChoices::at(new DateTimeImmutable('2026-03-29T01:00:00Z'));

        $this->assertSame('(UTC+01:00) Europe/Berlin - 1:59 AM', $before[TimezoneIds::idOf('Europe/Berlin')]);
        $this->assertSame('(UTC+02:00) Europe/Berlin - 3:00 AM', $after[TimezoneIds::idOf('Europe/Berlin')]);
        $this->assertSame('(UTC+02:00) Europe/Paris - 3:00 AM', $after[TimezoneIds::idOf('Europe/Paris')]);
        $this->assertSame('(UTC+00:00) UTC - 1:00 AM', $after[TimezoneIds::UTC]);
        $this->assertSame('(UTC+05:30) Asia/Kolkata - 6:30 AM', $after[TimezoneIds::idOf('Asia/Kolkata')]);
        $this->assertSame('(UTC-04:00) America/NewYork - 9:00 PM', $after[TimezoneIds::idOf('America/New_York')]);
    }
}
