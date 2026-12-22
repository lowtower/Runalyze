<?php

declare(strict_types=1);

namespace Runalyze\Parser\Activity\Common;

use DateTimeImmutable;
use Runalyze\Util\LocalTime;

trait StrtotimeWithLocalTimezoneOffsetTrait
{
    /**
     * Timestamps are given in UTC but local timezone offset has to be considered!
     */
    protected function strtotime(string $string): int
    {
        if (str_ends_with($string, 'Z')) {
            return LocalTime::fromServerTime(new DateTimeImmutable(substr($string, 0, -1) . ' UTC')->getTimestamp())->getTimestamp();
        }

        return LocalTime::fromString($string)->getTimestamp();
    }
}
