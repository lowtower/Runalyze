<?php

declare(strict_types=1);

namespace Runalyze\Util;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\WeekStart;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class TimeTest extends \PHPUnit\Framework\TestCase
{
    public function testDiffInDays(): void
    {
        $this->assertEquals(0, Time::diffInDays(new DateTimeImmutable('2000-12-05 00:00')->getTimestamp(), new DateTimeImmutable('2000-12-05 00:00')->getTimestamp()));
        $this->assertEquals(0, Time::diffInDays(new DateTimeImmutable('2000-12-05 00:00')->getTimestamp(), new DateTimeImmutable('2000-12-05 23:59')->getTimestamp()));
        $this->assertEquals(1, Time::diffInDays(new DateTimeImmutable('2000-12-05 00:00')->getTimestamp(), new DateTimeImmutable('2000-12-06 00:00')->getTimestamp()));
        $this->assertEquals(5, Time::diffInDays(new DateTimeImmutable('2000-12-05 00:00')->getTimestamp(), new DateTimeImmutable('2000-12-10 00:00')->getTimestamp()));
        $this->assertEquals(4, Time::diffInDays(new DateTimeImmutable('2000-12-05 17:00')->getTimestamp(), new DateTimeImmutable('2000-12-10 15:00')->getTimestamp()));
        $this->assertEquals(5, Time::diffInDays(new DateTimeImmutable('2000-12-05 18:00')->getTimestamp(), new DateTimeImmutable('2000-12-11 13:00')->getTimestamp()));
        $this->assertEquals(365, Time::diffInDays(new DateTimeImmutable('2000-12-05 00:00')->getTimestamp(), new DateTimeImmutable('2001-12-05 00:00')->getTimestamp()));
    }

    public function testDiffOfDays(): void
    {
        $this->assertSame(0, Time::diffOfDates('2006-09-07', '2006-09-07'));
        $this->assertSame(1, Time::diffOfDates('2006-09-06', '2006-09-07'));
        $this->assertSame(2, Time::diffOfDates('2006-09-05', '2006-09-07'));
        $this->assertSame(10, Time::diffOfDates('2006-08-28', '2006-09-07'));
        $this->assertSame(31, Time::diffOfDates('2006-08-07', '2006-09-07'));

        $this->assertSame(2, Time::diffOfDates('2014-03-30', '2014-04-01'));
    }

    public function testIsToday(): void
    {
        $this->assertTrue(Time::isToday(time()));
        $this->assertTrue(Time::isToday(new DateTimeImmutable('today')->getTimestamp()));
        $this->assertTrue(Time::isToday(new DateTimeImmutable('today 23:59')->getTimestamp()));
        $this->assertFalse(Time::isToday(new DateTimeImmutable('yesterday 23:00')->getTimestamp()));
        $this->assertFalse(Time::isToday(new DateTimeImmutable('tomorrow 00:10')->getTimestamp()));
    }

    public function testWeekstartAndWeekend(): void
    {
        $weekStart = new WeekStart(new FakeTranslator(), WeekStart::MONDAY);

        $today = new DateTimeImmutable('2015-09-17 10:22:20')->getTimestamp();
        $start = new DateTimeImmutable('2015-09-14 00:00')->getTimestamp();
        $end = new DateTimeImmutable('2015-09-20 23:59:59')->getTimestamp();

        $this->assertSame($start, Time::weekstart($today));
        $this->assertSame($end, Time::weekend($today));
        $this->assertSame($start, Time::weekstart($end));
        $this->assertSame($start, Time::weekstart($today, weekStart: $weekStart));
        $this->assertSame($end, Time::weekend($today, weekStart: $weekStart));
    }

    public function testWeekstartAndWeekendForSundaySimple(): void
    {
        $weekStart = new WeekStart(new FakeTranslator(), WeekStart::SUNDAY);

        $today = new DateTimeImmutable('2015-09-17 10:22:20')->getTimestamp();
        $start = new DateTimeImmutable('2015-09-13 00:00')->getTimestamp();
        $end = new DateTimeImmutable('2015-09-19 23:59:59')->getTimestamp();

        $this->assertSame($start, Time::weekstart($today, weekStart: $weekStart));
        $this->assertSame($end, Time::weekend($today, weekStart: $weekStart));
    }

    public function testWeekstartAndWeekendForSundayBug(): void
    {
        $weekStart = new WeekStart(new FakeTranslator(), WeekStart::SUNDAY);

        $today = new DateTimeImmutable('2015-10-25 00:00')->getTimestamp();
        $end = new DateTimeImmutable('2015-10-31 23:59:59')->getTimestamp();

        $this->assertSame($today, Time::weekstart($today, weekStart: $weekStart));
        $this->assertSame($today, Time::weekstart($end, weekStart: $weekStart));
        $this->assertSame($end, Time::weekend($today, weekStart: $weekStart));
        $this->assertSame($end, Time::weekend($end, weekStart: $weekStart));
    }
}
