<?php

declare(strict_types=1);

namespace Runalyze\Mathematics\Distribution;

/**
 * Empirical distribution for time series
 */
class TimeSeries extends EmpiricalDistribution
{
    /**
     * @param array<int, float|int|numeric-string|null> $data array of data points
     * @param array<int, float|int|numeric-string|null> $time continuous time points
     *
     * @throws \InvalidArgumentException
     */
    public function __construct(array $data, array $time)
    {
        if ($time === []) {
            throw new \InvalidArgumentException('Time array must not be empty.');
        }

        if (count($time) < count($data)) {
            throw new \InvalidArgumentException('Time array must be at least as large as data array.');
        }

        $this->Histogram = [];
        $lastTime = 0;

        foreach ($data as $i => $val) {
            if ($time[$i] < $lastTime) {
                throw new \InvalidArgumentException(
                    'Time values must be ordered ascending.'
                );
            }

            if ($val !== null) {
                $key = (string) $val;
                $this->Histogram[$key] = ($this->Histogram[$key] ?? 0) + (int) ($time[$i] - $lastTime);
            }

            $lastTime = $time[$i];
        }
    }
}
