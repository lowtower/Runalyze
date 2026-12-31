<?php

declare(strict_types=1);

namespace App\Component\Activity;

final class RpeBadge
{
    public static function render(?int $rpe): string
    {
        if ($rpe === null || $rpe < 1 || $rpe > 10) {
            return '';
        }

        return sprintf('<span class="rpe-icon" style="border-color:var(--color-zone-%d);">%d</span>', ceil($rpe / 2), $rpe);
    }
}
