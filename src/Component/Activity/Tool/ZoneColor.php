<?php

declare(strict_types=1);

namespace App\Component\Activity\Tool;

/**
 * Colors of the theme for the zones of an activity, from easy to hard
 */
final readonly class ZoneColor
{
    public const array ALL = ['var(--color-zone-1)', 'var(--color-zone-2)', 'var(--color-zone-3)', 'var(--color-zone-4)', 'var(--color-zone-5)'];

    /**
     * @param int $position 1 for the easiest zone, 0 for everything below it
     * @param int<1, max> $numberOfZones
     */
    public static function forPosition(int $position, int $numberOfZones): ?string
    {
        return $position <= 0 ? null : self::ALL[(int) ceil(count(self::ALL) * $position / $numberOfZones) - 1];
    }
}
