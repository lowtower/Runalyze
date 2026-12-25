<?php

declare(strict_types=1);

namespace Runalyze\Util;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Group;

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
}
