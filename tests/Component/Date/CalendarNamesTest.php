<?php

declare(strict_types=1);

namespace App\Tests\Component\Date;

use App\Component\Date\CalendarNames;
use App\Tests\Fake\FakeTranslator;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('default')]
final class CalendarNamesTest extends TestCase
{
    public function testNamesMatchTheNamesOfPhp(): void
    {
        $translator = new FakeTranslator();

        for ($month = 1; $month <= 12; ++$month) {
            $date = new DateTimeImmutable()->setDate(2026, $month, $month);

            $this->assertSame($date->format('F'), CalendarNames::month($translator, $month));
            $this->assertSame($date->format('M'), CalendarNames::shortMonth($translator, $month));
        }

        for ($day = 1; $day <= 7; ++$day) {
            $date = new DateTimeImmutable()->setDate(2026, 1, $day);

            $this->assertSame($date->format('l'), CalendarNames::weekday($translator, (int) $date->format('w')));
            $this->assertSame($date->format('D'), CalendarNames::shortWeekday($translator, (int) $date->format('N')));
        }
    }
}
