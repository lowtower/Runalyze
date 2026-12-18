<?php

declare(strict_types=1);

namespace Runalyze\Util;

use PHPUnit\Framework\Attributes\Group;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\WeekStart;
use Runalyze\Tests\Fake\FakeTranslator;

#[Group('default')]
final class TimeTest extends \PHPUnit\Framework\TestCase
{
    public function testDiffInDays(): void
    {
        $this->assertEquals(0, Time::diffInDays(mktime(0, 0, 0, 12, 5, 2000), mktime(0, 0, 0, 12, 5, 2000)));
        $this->assertEquals(0, Time::diffInDays(mktime(0, 0, 0, 12, 5, 2000), mktime(23, 59, 0, 12, 5, 2000)));
        $this->assertEquals(1, Time::diffInDays(mktime(0, 0, 0, 12, 5, 2000), mktime(0, 0, 0, 12, 6, 2000)));
        $this->assertEquals(5, Time::diffInDays(mktime(0, 0, 0, 12, 5, 2000), mktime(0, 0, 0, 12, 10, 2000)));
        $this->assertEquals(4, Time::diffInDays(mktime(17, 0, 0, 12, 5, 2000), mktime(15, 0, 0, 12, 10, 2000)));
        $this->assertEquals(5, Time::diffInDays(mktime(18, 0, 0, 12, 5, 2000), mktime(13, 0, 0, 12, 11, 2000)));
        $this->assertEquals(365, Time::diffInDays(mktime(0, 0, 0, 12, 5, 2000), mktime(0, 0, 0, 12, 5, 2001)));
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
        $this->assertTrue(Time::isToday(mktime(0, 0, 0)));
        $this->assertTrue(Time::isToday(mktime(23, 59, 0)));
        $this->assertFalse(Time::isToday(mktime(-1, 0, 0)));
        $this->assertFalse(Time::isToday(mktime(24, 10, 0)));
    }

    public function testWeekstartAndWeekend(): void
    {
        $weekStart = new WeekStart(new FakeTranslator(), WeekStart::MONDAY);

        $today = mktime(10, 22, 20, 9, 17, 2015);
        $start = mktime(0, 0, 0, 9, 14, 2015);
        $end = mktime(23, 59, 50, 9, 20, 2015);

        $this->assertSame($start, Time::weekstart($today));
        $this->assertSame($end, Time::weekend($today));
        $this->assertSame($start, Time::weekstart($end));
        $this->assertEquals($start, Time::weekstart($today, weekStart: $weekStart));
        $this->assertEquals($end, Time::weekend($today, weekStart: $weekStart));
    }

    public function testWeekstartAndWeekendForSundaySimple(): void
    {
        $weekStart = new WeekStart(new FakeTranslator(), WeekStart::SUNDAY);

        $today = mktime(10, 22, 20, 9, 17, 2015);
        $start = mktime(0, 0, 0, 9, 13, 2015);
        $end = mktime(23, 59, 50, 9, 19, 2015);

        $this->assertEquals($start, Time::weekstart($today, weekStart: $weekStart));
        $this->assertEquals($end, Time::weekend($today, weekStart: $weekStart));
    }

    public function testWeekstartAndWeekendForSundayBug(): void
    {
        $weekStart = new WeekStart(new FakeTranslator(), WeekStart::SUNDAY);

        $today = mktime(0, 0, 0, 10, 25, 2015);
        $end = mktime(23, 59, 50, 10, 31, 2015);

        $this->assertEquals($today, Time::weekstart($today, weekStart: $weekStart));
        $this->assertEquals($today, Time::weekstart($end, weekStart: $weekStart));
        $this->assertEquals($end, Time::weekend($today, weekStart: $weekStart));
        $this->assertEquals($end, Time::weekend($end, weekStart: $weekStart));
    }
}
