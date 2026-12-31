<?php

declare(strict_types=1);

namespace App\Services\Import;

class TimezoneLookupException extends \Exception
{
    public const string TIMEZONE_DB_NOT_AVAILABLE = 'Timezone database is missing.';

    public const string INVALID_DATABASE = 'Timezone index is outdated or invalid.';
}
