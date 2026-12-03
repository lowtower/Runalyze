<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use Symfony\Component\HttpFoundation\Request;

final class SharedAthleteRequest
{
    public const string ACCOUNT_ID_ATTRIBUTE = '_shared_athlete_account_id';

    public static function accountId(?Request $request): ?int
    {
        $accountId = $request?->attributes->get(self::ACCOUNT_ID_ATTRIBUTE);

        return is_int($accountId) && $accountId > 0 ? $accountId : null;
    }
}
