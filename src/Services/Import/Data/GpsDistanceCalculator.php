<?php

namespace App\Services\Import\Data;

use App\Component\Map\GpsDistance;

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
                    $distance += GpsDistance::between($lastPosition[0], $lastPosition[1], $latitude, $longitude);
                }

                $lastPosition = [$latitude, $longitude];
            }

            $data->Distance[$i] = $distance;
        }
    }
}
