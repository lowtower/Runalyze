<?php

declare(strict_types=1);

namespace App\Component\Installation;

use RuntimeException;

final class InstallationFailed extends RuntimeException
{
    public static function databaseInspectionFailed(): self
    {
        return new self('Could not inspect the database. Check the connection and permissions.');
    }
}
