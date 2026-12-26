<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Tool;

use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Math\Distribution;

/**
 * Time, sums and averages for each value of a series, e.g. the distance for each heart rate
 */
final readonly class TrackdataDistribution
{
    private Distribution $distribution;

    /**
     * @var array<int|string, array<string, float|int>>
     */
    private array $data;

    /**
     * @param string $key series that is grouped by its values
     * @param list<string> $keysToSum ascending series, e.g. the distance
     * @param list<string> $keysToAverage
     * @throws \InvalidArgumentException
     */
    public function __construct(TrackSeries $trackdata, string $key, array $keysToSum = [], array $keysToAverage = [])
    {
        $values = $trackdata->get($key);
        $time = $trackdata->get(TrackSeries::TIME);
        $this->distribution = Distribution::fromTimeSeries($values, $time);

        $histogram = $this->distribution->histogram();
        $data = array_fill_keys(array_keys($histogram), array_fill_keys([...$keysToSum, ...$keysToAverage], 0));

        foreach ($keysToSum as $keyToSum) {
            $series = $trackdata->has($keyToSum) ? $trackdata->get($keyToSum) : [];

            foreach ($values as $i => $value) {
                if ($value !== null) {
                    $data[(string) $value][$keyToSum] += ($series[$i] ?? 0) - ($series[$i - 1] ?? 0);
                }
            }
        }

        foreach ($keysToAverage as $keyToAverage) {
            $series = $trackdata->has($keyToAverage) ? $trackdata->get($keyToAverage) : [];

            foreach ($values as $i => $value) {
                if ($value !== null && $histogram[(string) $value] > 0) {
                    $data[(string) $value][$keyToAverage] += ($series[$i] ?? 0) * ($time[$i] - ($time[$i - 1] ?? 0)) / $histogram[(string) $value];
                }
            }
        }

        $this->data = $data;
    }

    /**
     * @return array<int|string, float|int> value => time [s], ordered by value
     */
    public function histogram(): array
    {
        return $this->distribution->histogram();
    }

    /**
     * @return array<int|string, array<string, float|int>> value => [key => sum or average]
     */
    public function data(): array
    {
        return $this->data;
    }
}
