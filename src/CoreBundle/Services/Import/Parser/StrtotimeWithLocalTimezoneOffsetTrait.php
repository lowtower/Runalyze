<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import\Parser;

use DateTimeImmutable;
use Runalyze\Bundle\CoreBundle\Component\Date\LocalTime;

trait StrtotimeWithLocalTimezoneOffsetTrait
{
    /**
     * Local time with the timezone offset of the start.
     *
     * The offset must not change during an activity, e.g. at the start or end of daylight saving time.
     */
    protected function strtotime(string $string): int
    {
        $timestamp = new DateTimeImmutable($string)->getTimestamp();
        $offsetInMinutes = $this->Container->Metadata->getTimezoneOffset();

        if ($offsetInMinutes === null) {
            return LocalTime::fromServerTime($timestamp)->getTimestamp();
        }

        return $timestamp + 60 * $offsetInMinutes;
    }
}
