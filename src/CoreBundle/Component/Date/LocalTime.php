<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Date;

use DateInterval;
use DateMalformedStringException;
use DateTimeImmutable;
use DateTimeZone;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\WeekStart;

/**
 * Local time means: 5pm is always 5pm, no matter in which time zone.
 * The time is stored as if it was in UTC. Do not compare its timestamp with
 * timestamps of other time zones.
 */
final class LocalTime extends DateTimeImmutable
{
    /**
     * @param int|null $timestampInNoTimezone timestamp, it is assumed that this timestamp is correctly shown in +00:00
     */
    public function __construct(?int $timestampInNoTimezone = null)
    {
        parent::__construct('@' . ($timestampInNoTimezone ?? time()));
    }

    /**
     * @param int $timestampInServerTimezone timestamp (created by time(), mktime(), ...) that will be corrected
     */
    public static function fromServerTime(int $timestampInServerTimezone): self
    {
        return new self($timestampInServerTimezone + new DateTimeImmutable()->setTimestamp($timestampInServerTimezone)->getOffset());
    }

    /**
     * @see http://php.net/manual/en/datetime.formats.php
     * @param string $dateTimeString date/time string, any timezone information (like +02:00) will be ignored
     * @throws DateMalformedStringException if the string is not a valid date
     */
    public static function fromString(string $dateTimeString): self
    {
        $dateTime = new DateTimeImmutable($dateTimeString);

        return new self($dateTime->getTimestamp() + $dateTime->getOffset());
    }

    public function toServerTime(): DateTimeImmutable
    {
        return new DateTimeImmutable($this->format('d.m.Y H:i:s'));
    }

    public function toServerTimestamp(): int
    {
        return $this->toServerTime()
            ->getTimestamp();
    }

    /**
     * Actual point in time, expressed with a fixed UTC offset.
     *
     * @param int|null $offsetInMinutes known offset from UTC, null if it has to be derived from the time zone
     */
    public function toInstant(?int $offsetInMinutes, DateTimeZone $fallbackTimezone): DateTimeImmutable
    {
        if ($offsetInMinutes === null) {
            $offsetInSeconds = new DateTimeImmutable($this->format('Y-m-d H:i:s'), $fallbackTimezone)->getOffset();
        } else {
            $offsetInSeconds = 60 * $offsetInMinutes;
        }

        $offset = sprintf('%s%s', $offsetInSeconds < 0 ? '-' : '+', gmdate('H:i', abs($offsetInSeconds)));

        return new DateTimeImmutable('@' . ($this->getTimestamp() - $offsetInSeconds))->setTimezone(new DateTimeZone($offset));
    }

    public function startOfWeek(?WeekStart $weekStart = null): self
    {
        $weekday = (int) $this->format('w');
        $daysSinceWeekStart = ($weekStart?->isMonday() ?? true) ? ($weekday + 6) % 7 : $weekday;

        return $this->sub(new DateInterval('P' . $daysSinceWeekStart . 'D'))->setTime(0, 0);
    }

    public function endOfWeek(?WeekStart $weekStart = null): self
    {
        return $this->startOfWeek($weekStart)
            ->add(new DateInterval('P6D'))
            ->setTime(23, 59, 59);
    }

    public function startOfMonth(): self
    {
        return $this->setDate((int) $this->format('Y'), (int) $this->format('m'), 1)->setTime(0, 0);
    }

    public function endOfMonth(): self
    {
        return $this->setDate((int) $this->format('Y'), (int) $this->format('m') + 1, 0)->setTime(23, 59, 59);
    }

    public function startOfYear(): self
    {
        return $this->setDate((int) $this->format('Y'), 1, 1)->setTime(0, 0);
    }

    public function endOfYear(): self
    {
        return $this->setDate((int) $this->format('Y'), 12, 31)->setTime(23, 59, 59);
    }
}
