<?php

declare(strict_types=1);

namespace Runalyze\Tests\Parser\Activity\Common\Data;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Runalyze\Parser\Activity\Common\Data\Metadata;
use Runalyze\Util\LocalTime;

#[Group('import')]
final class MetadataTest extends TestCase
{
    #[DataProvider('invalidDates')]
    public function testInvalidDateKeepsTheKnownTimestamp(string $date): void
    {
        $metadata = new Metadata();
        $metadata->setTimestamp(1_700_000_000, 60);

        $metadata->setTimestampAndTimezoneOffsetWithUtcFixFrom($date);

        $this->assertSame(1_700_000_000, $metadata->getTimestamp());
        $this->assertSame(60, $metadata->getTimezoneOffset());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidDates(): iterable
    {
        yield 'with UTC suffix' => ['not-a-dateZ'];
        yield 'without UTC suffix' => ['not-a-date'];
    }

    #[DataProvider('timesCloseToAClockChange')]
    public function testOffsetOfUtcTimeIsTheOffsetAtThatMoment(string $timezone, string $utcTime, string $localTime, int $offset): void
    {
        $originalTimezone = date_default_timezone_get();
        date_default_timezone_set($timezone);

        try {
            $metadata = new Metadata();
            $metadata->setTimestampAndTimezoneOffsetWithUtcFixFrom($utcTime);
        } finally {
            date_default_timezone_set($originalTimezone);
        }

        $this->assertSame($localTime, LocalTime::date('Y-m-d H:i:s', $metadata->getTimestamp()));
        $this->assertSame($offset, $metadata->getTimezoneOffset());
    }

    /**
     * @return iterable<string, array{string, string, string, int}>
     */
    public static function timesCloseToAClockChange(): iterable
    {
        yield 'Berlin before summer time' => ['Europe/Berlin', '2026-03-29T00:30:00Z', '2026-03-29 01:30:00', 60];
        yield 'Berlin after summer time started' => ['Europe/Berlin', '2026-03-29T01:30:00Z', '2026-03-29 03:30:00', 120];
        yield 'New York after summer time started' => ['America/New_York', '2026-03-08T08:00:00Z', '2026-03-08 04:00:00', -240];
    }
}
