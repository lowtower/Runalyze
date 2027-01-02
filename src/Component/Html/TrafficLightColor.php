<?php

declare(strict_types=1);

namespace App\Component\Html;

final class TrafficLightColor
{
    /**
     * @param float $value from 0 (success) over 50 (warning) to 100 (error)
     * @return string CSS color mixed of two theme colors
     */
    public static function forValue(float $value): string
    {
        $share = max(0, min(100, $value)) * 2;

        if ($share <= 100) {
            return sprintf('color-mix(in oklab, var(--color-warning) %d%%, var(--color-success))', round($share));
        }

        return sprintf('color-mix(in oklab, var(--color-error) %d%%, var(--color-warning))', round($share - 100));
    }
}
