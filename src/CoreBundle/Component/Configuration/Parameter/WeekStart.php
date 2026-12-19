<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter;

use Runalyze\Parameter\Select;
use Runalyze\Util\LocalTime;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Parameter to set first day of week
 *
 * The internal value of this class is the value returned by date('w') which
 * equals numeric representation of the day of the week based on ISO-8601
 * modulo 7, i.e. 1 for Monday and 0 for Sunday.
 *
 * @author Hannes Christiansen
 * @author Michael Pohl <michael@runalyze.de>
 */
class WeekStart extends Select
{
    /**
     * Monday
     */
    public const int MONDAY = 1;

    /**
     * Saturday
     */
    public const int SATURDAY = 6;

    /**
     * Sunday
     */
    public const int SUNDAY = 0;

    public function __construct(
        TranslatorInterface $translator,
        int|string $default = self::MONDAY
    ) {
        parent::__construct((string) $default, [
            'options' => [
                self::MONDAY => $translator->trans('Monday'),
                // Saturday is not supported by MySQL as first day of the week
                // self::SATURDAY => 'Saturday',
                self::SUNDAY => $translator->trans('Sunday'),
            ],
        ]);
    }

    public function isMonday(): bool
    {
        return $this->value() == self::MONDAY;
    }

    public function isSaturday(): bool
    {
        return $this->value() == self::SATURDAY;
    }

    public function isSunday(): bool
    {
        return $this->value() == self::SUNDAY;
    }

    public function differenceToMondayInDays(): int
    {
        if ($this->value() == self::SATURDAY) {
            return -2;
        }

        if ($this->value() == self::SUNDAY) {
            return -1;
        }

        return 0;
    }

    public function unit(): mixed
    {
        return $this->value();
    }

    /**
     * With $transformToServerTime, the supplied timestamp represents a local date encoded in UTC.
     * Otherwise, interpret the timestamp in the process timezone for legacy callers.
     */
    public function phpWeek(int|bool $now = false, bool $transformToServerTime = false): int
    {
        if ($now === false) {
            $now = time();
            $transformToServerTime = false;
        }

        $timestamp = $transformToServerTime ? (int) $now : LocalTime::fromServerTime((int) $now)->getTimestamp();

        return (int) gmdate('W', $timestamp + ($this->isSunday() ? 86400 : 0));
    }

    /**
     * Fixed version to get correct mysql week
     * @see https://github.com/Runalyze/Runalyze/issues/1941
     *
     * @return string Query part to select correct week number
     */
    public function mysqlWeek(string $dateString): string
    {
        if ($this->isSunday()) {
            return 'WEEK(DATE_ADD(' . $dateString . ', INTERVAL 1 DAY), 3)';
        }

        return 'WEEK(' . $dateString . ', 3)';
    }

    public function mysqlYearWeek(string $dateString): string
    {
        return 'YEAR' . $this->mysqlWeek($dateString);
    }

    public function firstDayOfWeekForStrtotime(): string
    {
        return match (true) {
            $this->isSunday() => 'sunday',
            $this->isSaturday() => 'saturday',
            default => 'monday',
        };
    }

    public function lastDayOfWeekForStrtotime(): string
    {
        return match (true) {
            $this->isSunday() => 'saturday',
            $this->isSaturday() => 'friday',
            default => 'sunday',
        };
    }
}
