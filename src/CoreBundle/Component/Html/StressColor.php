<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Html;

final class StressColor
{
    /**
     * @param float $stress from 0 (grey) to 100 (red)
     * @return string hexadecimal color with leading "#"
     */
    public static function forValue(float $stress): string
    {
        $greenAndBlue = 200 - 2 * (int) max(0, min(100, $stress));

        return sprintf('#c8%1$02x%1$02x', $greenAndBlue);
    }
}
