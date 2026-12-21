<?php

declare(strict_types=1);

namespace Runalyze\Mathematics\Distribution;

/**
 * Multiple time series
 *
 * Collection of multiple empirical distributions.
 * This class is way more efficient to calculate time series statistics for multiple series with
 * same time axis.
 */
class MultipleTimeSeries
{
    /**
     * @var EmpiricalDistribution[]
     */
    protected array $Distributions = [];

    /**
     * @var float[]
     */
    protected array $Quantiles = [];

    /**
     * @param float[] $quantiles
     */
    public function setQuantiles(array $quantiles): void
    {
        $this->Quantiles = $quantiles;
    }

    /**
     * @param array<string, array<int, float|int|string|null>> $dataOfMultipleSeries array of multiple data series, array keys are used to get single distributions
     * @param array<int, float|int> $time continuous time points
     * @param array<int, string> $keysThatAllowZero by default '0' is removed from all histograms
     *
     * @throws \InvalidArgumentException
     */
    public function generateDistributionsFor(array $dataOfMultipleSeries, array $time, array $keysThatAllowZero = []): void
    {
        if ($time === []) {
            throw new \InvalidArgumentException('Time array must not be empty.');
        }

        $histograms = $this->generateHistogramsFor($dataOfMultipleSeries, $time);

        $this->removeZerosFrom($histograms, array_diff(array_keys($dataOfMultipleSeries), $keysThatAllowZero));
        $this->generateDistributions($histograms);
    }

    /**
     * @param array<string, array<int, float|int|string|null>> $dataOfMultipleSeries array of multiple data series, array keys are used to get single distributions
     * @param array<int, float|int> $time Continuous ascending time points beginning at zero or later.
     * @return array<string, array<int|string, float|int>>
     */
    protected function generateHistogramsFor(array $dataOfMultipleSeries, array $time): array
    {
        $lastTime = 0.0;
        $dataKeys = array_keys($dataOfMultipleSeries);
        $histograms = $this->getEmptyArraysForKeys($dataKeys);

        foreach ($time as $i => $currentTime) {
            if ($currentTime < $lastTime) {
                throw new \InvalidArgumentException(
                    'Time values must be ordered ascending.'
                );
            }

            $deltaTime = $currentTime - $lastTime;

            foreach ($dataKeys as $key) {
                if (! array_key_exists($i, $dataOfMultipleSeries[$key])) {
                    continue;
                }

                $value = $dataOfMultipleSeries[$key][$i];

                if ($value === null) {
                    continue;
                }

                if (! isset($histograms[$key][$value])) {
                    $histograms[$key][$value] = $deltaTime;
                } else {
                    $histograms[$key][$value] += $deltaTime;
                }
            }

            $lastTime = $currentTime;
        }

        return $histograms;
    }

    /**
     * @param array<string, array<int|string, float|int>> $histograms
     * @param string[] $keys
     */
    protected function removeZerosFrom(array &$histograms, array $keys): void
    {
        foreach ($keys as $key) {
            if (isset($histograms[$key][0])) {
                unset($histograms[$key][0]);
            }
        }
    }

    /**
     * @param mixed[][] $histograms ['key a' => histogram, ...]
     */
    protected function generateDistributions(array $histograms): void
    {
        foreach ($histograms as $key => $histogram) {
            $this->Distributions[$key] = new EmpiricalDistribution($histogram, true);
            $this->Distributions[$key]->calculateStatistic($this->Quantiles);
        }
    }

    /**
     * @param int[]|string[] $keys keys that will appear as indices
     * @return array<int|string, array{}> ['key a' => [], ...]
     */
    protected function getEmptyArraysForKeys(array $keys): array
    {
        $collection = [];

        foreach ($keys as $key) {
            $collection[$key] = [];
        }

        return $collection;
    }

    /**
     * @param mixed $key key must have been a key in array of data series
     *
     * @throws \InvalidArgumentException
     */
    public function getDistribution($key): EmpiricalDistribution
    {
        if (! isset($this->Distributions[$key])) {
            throw new \InvalidArgumentException('Unknown distribution key "' . $key . '"');
        }

        return $this->Distributions[$key];
    }
}
