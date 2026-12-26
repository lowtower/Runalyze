<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Map;

final class GpsDistance
{
    private const float KILOMETERS_PER_MILE = 1.609344;

    /**
     * @return float [km]
     */
    public static function between(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $rad1 = deg2rad($lat1);
        $rad2 = deg2rad($lat2);
        $angle = rad2deg(acos(sin($rad1) * sin($rad2) + cos($rad1) * cos($rad2) * cos(deg2rad($lon1 - $lon2))));
        $miles = $angle * 60 * 1.1515;

        return is_nan($miles) ? 0.0 : $miles * self::KILOMETERS_PER_MILE;
    }
}
