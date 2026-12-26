<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

final class RpeBadge
{
    private const array BORDER_COLORS = [
        1 => '#225ea8',
        2 => '#41b6c4',
        3 => '#41b6c4',
        4 => '#a1dab4',
        5 => '#a1dab4',
        6 => '#fecc5c',
        7 => '#fecc5c',
        8 => '#fd8d3c',
        9 => '#fd8d3c',
        10 => '#e31a1c',
    ];

    public static function render(?int $rpe): string
    {
        if ($rpe === null || ! isset(self::BORDER_COLORS[$rpe])) {
            return '';
        }

        return '<span class="rpe-icon" style="border-color:' . self::BORDER_COLORS[$rpe] . ';">' . $rpe . '</span>';
    }
}
