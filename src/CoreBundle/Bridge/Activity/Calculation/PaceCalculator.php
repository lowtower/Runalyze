<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation;

use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Entity\Trackdata;

class PaceCalculator
{
    /**
     * Points that are closer together get the same pace [km]
     */
    private const float MINIMAL_DISTANCE = 0.001;

    public function calculateFor(Trackdata $trackData): void
    {
        $pace = null;

        if ($trackData->hasTime() && $trackData->hasDistance()) {
            $legacyTrackData = new TrackSeries([
                TrackSeries::TIME => $trackData->getTime(),
                TrackSeries::DISTANCE => $trackData->getDistance(),
            ]);
            $pace = self::calculateSeries($legacyTrackData);
        }

        $trackData->setPace($pace);
    }

    /**
     * @return list<float> [s/km], 0 for points without a distance
     */
    public static function calculateSeries(TrackSeries $trackData): array
    {
        if (! $trackData->has(TrackSeries::TIME) || ! $trackData->has(TrackSeries::DISTANCE)) {
            return [];
        }

        $times = $trackData->time();
        $distances = $trackData->distance();
        $lastIndex = count($distances) - 1;
        $series = [];

        for ($start = 0; $start < $lastIndex; $start = $end) {
            $target = $start === 0 && $distances[0] < self::MINIMAL_DISTANCE
                ? self::MINIMAL_DISTANCE
                : $distances[$start] + self::MINIMAL_DISTANCE;
            $end = $start + 1;

            while ($end < $lastIndex && $distances[$end] < $target) {
                ++$end;
            }

            $pace = self::pace($times[$end] - $times[$start], $distances[$end] - $distances[$start]);
            array_push($series, ...array_fill(0, $start === 0 ? $end + 1 : $end - $start, $pace));
        }

        return $series;
    }

    /**
     * @param int<1, max> $size number of consecutive points that get their average pace
     * @return list<float> [s/km], 0 for points without a distance
     */
    public static function calculateSeriesInSections(TrackSeries $trackData, int $size): array
    {
        if (! $trackData->has(TrackSeries::TIME) || ! $trackData->has(TrackSeries::DISTANCE)) {
            return [];
        }

        $times = $trackData->time();
        $distances = $trackData->distance();
        $count = count($distances);
        $previousTime = 0;
        $previousDistance = 0;
        $series = [];

        for ($start = 0; $start < $count; $start += $size) {
            $end = min($start + $size, $count - 1);
            $pace = self::pace($times[$end] - $previousTime, $distances[$end] - $previousDistance);
            array_push($series, ...array_fill(0, min($size, $count - $start), $pace));
            $previousTime = $times[$end];
            $previousDistance = $distances[$end];
        }

        return $series;
    }

    private static function pace(float|int $duration, float|int $distance): float
    {
        return $distance > 0 ? round($duration / $distance) : 0.0;
    }
}
