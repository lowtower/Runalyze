<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Tool;

use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;

/**
 * Averages weighted by time. Zeros are ignored unless a series contains nothing else.
 */
final readonly class TrackdataAverages
{
    /**
     * @var array<string, float|null>
     */
    private array $averages;

    /**
     * @param list<string> $keys
     * @throws \InvalidArgumentException
     */
    public function __construct(TrackSeries $trackdata, array $keys)
    {
        if (! $trackdata->has(TrackSeries::TIME)) {
            throw new \InvalidArgumentException('Trackdata must have time data.');
        }

        if ($trackdata->totalTime() <= 0) {
            throw new \InvalidArgumentException("Trackdata's time array must not be empty.");
        }

        $time = $trackdata->get(TrackSeries::TIME);
        $averages = [];

        foreach ($keys as $key) {
            $averages[$key] = $trackdata->has($key) ? self::averageOf($trackdata->get($key), $time) : null;
        }

        $this->averages = $averages;
    }

    /**
     * @param array<int, float|int|numeric-string|null> $values
     * @param array<int, float|int> $time
     */
    private static function averageOf(array $values, array $time): float
    {
        $sum = 0.0;
        $duration = 0;
        $previousTime = 0;

        foreach ($time as $i => $currentTime) {
            $value = (float) ($values[$i] ?? 0);

            if ($value !== 0.0) {
                $sum += ($currentTime - $previousTime) * $value;
                $duration += $currentTime - $previousTime;
            }

            $previousTime = $currentTime;
        }

        return $duration > 0 ? $sum / $duration : 0.0;
    }

    /**
     * @return float|null null if there is no data
     * @throws \InvalidArgumentException
     */
    public function average(string $key): ?float
    {
        if (! array_key_exists($key, $this->averages)) {
            throw new \InvalidArgumentException('No average calculated for "' . $key . '".');
        }

        return $this->averages[$key];
    }
}
