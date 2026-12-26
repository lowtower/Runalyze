<?php

namespace Runalyze\Bundle\CoreBundle\Services\Import\Data;

final class GpsDistanceCalculator
{
    /**
     * Points without a position keep the distance of the last known position.
     */
    public function calculateDistancesFor(ContinuousData $data): void
    {
        $distance = 0.0;
        $lastPosition = null;

        foreach ($data->Latitude as $i => $latitude) {
            $longitude = $data->Longitude[$i] ?? null;

            if ($latitude !== null && $longitude !== null) {
                if ($lastPosition !== null) {
                    $distance += self::gpsDistance($lastPosition[0], $lastPosition[1], $latitude, $longitude);
                }

                $lastPosition = [$latitude, $longitude];
            }

            $data->Distance[$i] = $distance;
        }
    }

    public static function gpsDistance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $rad1 = deg2rad($lat1);
        $rad2 = deg2rad($lat2);
        $dist = sin($rad1) * sin($rad2) + cos($rad1) * cos($rad2) * cos(deg2rad($lon1 - $lon2));
        $dist = acos($dist);
        $dist = rad2deg($dist);

        $miles = $dist * 60 * 1.1515;

        if (is_nan($miles)) {
            return 0.0;
        }

        return $miles * 1.609344;
    }
}
