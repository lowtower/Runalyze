<?php

declare(strict_types=1);

namespace App\Services\Import\Parser;

use App\Component\Math\NumericStringConverter;

final class AltitudeConverter
{
    /**
     * FIT files have steps of 0.2 m. More decimals only increase the size of the database.
     */
    public const int DECIMALS = 1;

    public static function toMeters(string $value): float|int|null
    {
        $altitude = NumericStringConverter::toNumber($value);

        return is_float($altitude) ? round($altitude, self::DECIMALS) : $altitude;
    }
}
