<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Tests\Component\Configuration\Parameter;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\WeekStart;
use Runalyze\Tests\Fake\FakeTranslator;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Group('default')]
final class WeekStartTest extends TestCase
{
    protected WeekStart $Object;

    protected function setUp(): void
    {
        $this->Object = new WeekStart(new FakeTranslator());
    }

    public function testNoneSet(): void
    {
        $this->assertTrue($this->Object->isMonday());
        $this->assertEquals(1, $this->Object->value());
        $this->assertFalse($this->Object->isSaturday());
        $this->assertFalse($this->Object->isSunday());
    }

    public function testMonday(): void
    {
        $this->Object->set(WeekStart::MONDAY);

        $this->assertEquals(1, $this->Object->value());
        $this->assertTrue($this->Object->isMonday());
        $this->assertFalse($this->Object->isSaturday());
        $this->assertFalse($this->Object->isSunday());
    }

    public function testSunday(): void
    {
        $this->Object->set(WeekStart::SUNDAY);

        $this->assertEquals(0, $this->Object->value());
        $this->assertFalse($this->Object->isMonday());
        $this->assertFalse($this->Object->isSaturday());
        $this->assertTrue($this->Object->isSunday());
    }

    public function testDifferenceToMondayInDays(): void
    {
        $this->Object->set(WeekStart::MONDAY);
        $this->assertSame(0, $this->Object->differenceToMondayInDays());

        $this->Object->set(WeekStart::SUNDAY);
        $this->assertSame(-1, $this->Object->differenceToMondayInDays());
    }

    public function testFirstAndLastDayOfWeekForStrtotime(): void
    {
        $this->Object->set(WeekStart::MONDAY);
        $this->assertSame('monday', $this->Object->firstDayOfWeekForStrtotime());
        $this->assertSame('sunday', $this->Object->lastDayOfWeekForStrtotime());

        $this->Object->set(WeekStart::SUNDAY);
        $this->assertSame('sunday', $this->Object->firstDayOfWeekForStrtotime());
        $this->assertSame('saturday', $this->Object->lastDayOfWeekForStrtotime());
    }

    public function testSaturdayIsNotAValidOptionAndFallsBackToMonday(): void
    {
        $this->Object->set(WeekStart::SATURDAY);

        $this->assertTrue($this->Object->isMonday());
    }

    public function testPhpWeekForSundayAtEndOfIsoYear(): void
    {
        $this->Object->set(WeekStart::SUNDAY);

        $this->assertSame(1, $this->Object->phpWeek(strtotime('2016-01-03 12:00:00')));
    }

    public function testPhpWeekForSundayWithinIsoYear(): void
    {
        $this->Object->set(WeekStart::SUNDAY);

        $this->assertSame(52, $this->Object->phpWeek(strtotime('2016-12-25 12:00:00')));
    }

    public function testPhpWeekForMonday(): void
    {
        $this->Object->set(WeekStart::MONDAY);

        $this->assertSame(44, $this->Object->phpWeek(strtotime('2015-10-26 12:00:00')));
    }

    public function testOmittedTimestampUsesCurrentProcessWeekEvenWithLocalFlag(): void
    {
        $this->Object->set(WeekStart::MONDAY);

        $before = (int) date('W');
        $defaultWeek = $this->Object->phpWeek();
        $weekWithLocalFlag = $this->Object->phpWeek(false, true);
        $after = (int) date('W');

        $this->assertContains($defaultWeek, [$before, $after]);
        $this->assertContains($weekWithLocalFlag, [$before, $after]);
    }

    public function testLocalWeekNumberDoesNotDependOnTheProcessTimezone(): void
    {
        $timezone = date_default_timezone_get();

        try {
            date_default_timezone_set('Pacific/Kiritimati');
            $localDate = gmmktime(12, 0, 0, 12, 31, 1994);
            $followingDay = gmmktime(12, 0, 0, 1, 1, 1995);

            $this->Object->set(WeekStart::MONDAY);
            $this->assertSame(52, $this->Object->phpWeek($localDate, true));
            $this->assertSame(52, $this->Object->phpWeek($followingDay, true));

            $this->Object->set(WeekStart::SUNDAY);
            $this->assertSame(52, $this->Object->phpWeek($localDate, true));
            $this->assertSame(1, $this->Object->phpWeek($followingDay, true));
        } finally {
            date_default_timezone_set($timezone);
        }
    }

    public function testOptionsUseInjectedTranslator(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'translated: ' . $id);

        $parameter = new WeekStart($translator);

        $this->assertSame([
            WeekStart::MONDAY => 'translated: Monday',
            WeekStart::SUNDAY => 'translated: Sunday',
        ], $parameter->options());
    }

    public function testSundayWeekBoundariesUsePersistedStringValue(): void
    {
        $weekStart = new WeekStart(new FakeTranslator(), '0');

        $this->assertTrue($weekStart->isSunday());
        $this->assertSame('sunday', $weekStart->firstDayOfWeekForStrtotime());
        $this->assertSame('saturday', $weekStart->lastDayOfWeekForStrtotime());

        $weekStart->set('1');
        $this->assertSame('monday', $weekStart->firstDayOfWeekForStrtotime());
        $this->assertSame('sunday', $weekStart->lastDayOfWeekForStrtotime());

        $weekStart->set('0');
        $this->assertSame('sunday', $weekStart->firstDayOfWeekForStrtotime());
        $this->assertSame('saturday', $weekStart->lastDayOfWeekForStrtotime());
    }
}
