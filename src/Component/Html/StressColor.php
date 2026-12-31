<?php

declare(strict_types=1);

namespace App\Component\Html;

final class StressColor
{
    /**
     * Dark enough for texts on white and light blue rows.
     */
    private const int GREY = 0x64;

    private const int RED = 0xC8;

    /**
     * @param float $stress from 0 (grey) to 100 (red)
     * @return string hexadecimal color with leading "#"
     */
    public static function forValue(float $stress): string
    {
        $share = max(0, min(100, $stress)) / 100;
        $greenAndBlue = (int) round(self::GREY * (1 - $share));

        return sprintf('#%1$02x%2$02x%2$02x', (int) round(self::GREY + (self::RED - self::GREY) * $share), $greenAndBlue);
    }
}
