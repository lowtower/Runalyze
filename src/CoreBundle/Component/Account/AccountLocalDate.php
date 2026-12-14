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
        $local = $instant->setTimezone(new DateTimeZone(Timezone::getFullNameByEnum($account->getTimezone())));

        return new DateTimeImmutable($local->format('Y-m-d'), new DateTimeZone('UTC'));
    }
}
