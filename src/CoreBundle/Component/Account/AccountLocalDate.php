<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Account;

use DateTimeImmutable;
use DateTimeZone;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Parameter\Application\Timezone;

final class AccountLocalDate
{
    /**
     * Represent the account's calendar date as UTC midnight, matching the
     * timezone-neutral timestamps used for stored activity dates.
     */
    public static function fromInstant(Account $account, DateTimeImmutable $instant): DateTimeImmutable
    {
        return self::localTimeFromInstant($account, $instant)->setTime(0, 0);
    }

    /**
     * Represent the account's wall-clock time as a timezone-neutral UTC timestamp.
     *
     * @throws \InvalidArgumentException if the timezone enum is unknown
     * @throws \DateInvalidTimeZoneException if the timezone is unavailable
     */
    public static function localTimeFromInstant(Account $account, DateTimeImmutable $instant): DateTimeImmutable
    {
        $local = $instant->setTimezone(new DateTimeZone(Timezone::getFullNameByEnum($account->getTimezone())));

        return $instant->setTimestamp($instant->getTimestamp() + $local->getOffset())->setTimezone(new DateTimeZone('UTC'));
    }
}
