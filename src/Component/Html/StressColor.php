<?php

declare(strict_types=1);

namespace App\Component\Html;

final class StressColor
{
    /**
     * @param float $stress from 0 (muted) to 100 (error)
     * @return string CSS color mixed of two theme colors
     */
    public static function forValue(float $stress): string
    {
        return sprintf('color-mix(in oklab, var(--color-error) %d%%, var(--color-muted))', round(max(0, min(100, $stress))));
    }
}
