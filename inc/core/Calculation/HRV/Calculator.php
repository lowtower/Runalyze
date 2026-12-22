<?php

/**
 * This file contains class::Calculator
 * @package Runalyze\Calculation\HRV
 */

namespace Runalyze\Calculation\HRV;

use Runalyze\Model\HRV\Entity;

/**
 * Calculate statistics for hrv data
 *
 * @author Hannes Christiansen
 * @package Runalyze\Calculation\HRV
 */
class Calculator
{
    protected Entity $Object;

    /**
     * 5 min sub intervals
     * @var int[]|float[]
     */
    protected array $SubIntervals = [];

    protected int $CurrentSubIntervalNum = 0;

    protected int $CurrentSubIntervalSum = 0;

    /**
     * Average r-r interval
     * @var float [ms]
     */
    protected float $Mean = 0.0;

    /**
     * Standard deviation of r-r intervals
     * @var float [ms]
     */
    protected float $SDNN = 0.0;

    /**
     * Standard deviation of 5 min averages of r-r intervals
     * @var float [ms]
     */
    protected float $SDANN = 0.0;

    /**
     * Root mean square of successive differences
     * @var float [ms]
     */
    protected float $RMSSD = 0.0;

    /**
     * Standard deviation of successive differences
     * @var float [ms]
     */
    protected float $SDSD = 0.0;

    /**
     * Proportion of successive differences larger than 50ms
     */
    protected float $pNN50 = 0.0;

    /**
     * Number of successive differences larger than 50ms
     */
    protected int $NN50 = 0;

    /**
     * Proportion of successive differences larger than 20ms
     */
    protected float $pNN20 = 0.0;

    /**
     * Number of successive differences larger than 20ms
     */
    protected int $NN20 = 0;

    /**
     * Percentage of filtered r-r intervals
     * @var float in [0.0, 1.0]
     */
    protected float $PercentageAnomalies = 0.0;

    /**
     * Calculator for hrv statistics
     *
     * http://www.zhb.uni-luebeck.de/epubs/ediss1118.pdf, 2.4.2.1 suggests a filter threshold of 75 %
     *
     * @param ?float $filterThreshold RR intervals are considered only if they differ from the preceding or following interval by less than XXX %
     * @param int $absoluteThreshold RR intervals above this threshold will be ignored (unless $filterThreshold is null)
     */
    public function __construct(Entity $hrvObject, ?float $filterThreshold = 0.75, int $absoluteThreshold = 2000)
    {
        $this->Object = clone $hrvObject;

        if ($filterThreshold !== null && $this->Object->num() > 0) {
            $this->filterByThreshold($filterThreshold, $absoluteThreshold);
        }
    }

    public function filteredObject(): Entity
    {
        return $this->Object;
    }

    /**
     * Remove all rr intervals that are not within [1 - $filterThreshold, 1 + $filterThreshold]-times their preceding/following interval
     */
    protected function filterByThreshold(float $filterThreshold, int $absoluteThreshold): void
    {
        $originalCount = $this->Object->num();

        $oldData = array_values(array_filter(
            $this->Object->data(),
            static fn (float|int|string|null $value): bool => $value !== null && $value != 0
        ));

        if ($oldData === []) {
            $this->PercentageAnomalies = $originalCount > 0 ? 1.0 : 0.0;
            $this->Object->set(Entity::DATA, []);

            return;
        }

        $newData = [$oldData[0]];
        $num = count($oldData);

        for ($i = 1; $i < $num; ++$i) {
            $ratioPreceding = $oldData[$i] / $oldData[$i - 1];
            $ratioFollowing = ($i < $num - 1) ? $oldData[$i] / $oldData[$i + 1] : 1;

            if (
                $oldData[$i] < $absoluteThreshold && (
                    (max($ratioPreceding, 1 / $ratioPreceding) <= 1 + $filterThreshold)
                    || (max($ratioFollowing, 1 / $ratioFollowing) <= 1 + $filterThreshold)
                )
            ) {
                $newData[] = $oldData[$i];
            }
        }

        $this->PercentageAnomalies = ($num - count($newData)) / $num;

        $this->Object->set(Entity::DATA, $newData);
    }

    /**
     * Average r-r interval
     * @return float [ms]
     */
    public function mean(): float
    {
        return $this->Mean;
    }

    /**
     * Standard deviation of r-r intervals
     * @return float [ms]
     */
    public function SDNN(): float
    {
        return $this->SDNN;
    }

    /**
     * Standard deviation of 5 min averages of r-r intervals
     * @return float [ms]
     */
    public function SDANN(): float
    {
        return $this->SDANN;
    }

    /**
     * Root mean square of successive differences
     * @return float [ms]
     */
    public function RMSSD(): float
    {
        return $this->RMSSD;
    }

    /**
     * Standard deviation of successive differences
     * @return float [ms]
     */
    public function SDSD(): float
    {
        return $this->SDSD;
    }

    /**
     * Proportion of successive differences larger than 50ms
     */
    public function pNN50(): float
    {
        return $this->pNN50;
    }

    /**
     * Proportion of successive differences larger than 20ms
     */
    public function pNN20(): float
    {
        return $this->pNN20;
    }

    /**
     * @return float in [0.0, 1.0]
     */
    public function percentageAnomalies(): float
    {
        return $this->PercentageAnomalies;
    }

    /**
     * Calculate all statistics
     */
    public function calculate(): void
    {
        if ($this->Object->num() < 2) {
            return;
        }

        $this->SubIntervals = [];
        $this->CurrentSubIntervalNum = 0;
        $this->CurrentSubIntervalSum = 0;
        $this->NN50 = 0;
        $this->NN20 = 0;

        $sum = 0;
        $sumSquaredDifferences = 0;
        $sumDifferences = 0;

        $this->loopThroughDataAndCalculate($sum, $sumDifferences, $sumSquaredDifferences);

        $this->Mean = $sum / $this->Object->num();
        $this->RMSSD = sqrt($sumSquaredDifferences / ($this->Object->num() - 1));

        $this->calculateSDNNbasedOnMean();
        $this->finishSubIntervalsForSDANN();
        $this->calculateSDSDfromMean($sumDifferences / $this->Object->num());
        $this->finishProportionStatistics();
    }

    /**
     * Loop through data and calculate sums
     */
    protected function loopThroughDataAndCalculate(int &$sum, int &$sumDifferences, int &$sumSquaredDifferences): void
    {
        $last = 0;

        foreach ($this->Object->data() as $ms) {
            if ($last) {
                $diff = abs($ms - $last);
                $sumSquaredDifferences += (int) ($diff * $diff);
                $sumDifferences += (int) $diff;

                if ($diff > 50) {
                    $this->NN50++;
                    $this->NN20++;
                } elseif ($diff > 20) {
                    $this->NN20++;
                }
            }

            $sum += (int) $ms;
            $last = $ms;

            $this->handleSubIntervalForSDANN((int) $ms);
        }
    }

    protected function calculateSDNNbasedOnMean(): void
    {
        $sum = 0;

        foreach ($this->Object->data() as $ms) {
            $sum += ($ms - $this->Mean) * ($ms - $this->Mean);
        }

        $this->SDNN = sqrt($sum / ($this->Object->num() - 1));
    }

    /**
     * Handle current sub interval
     */
    protected function handleSubIntervalForSDANN(int $ms): void
    {
        $this->CurrentSubIntervalNum++;
        $this->CurrentSubIntervalSum += $ms;

        if ($this->CurrentSubIntervalSum > 5 * 60 * 1000) {
            $this->SubIntervals[] = $this->CurrentSubIntervalSum / $this->CurrentSubIntervalNum;

            $this->CurrentSubIntervalNum = 0;
            $this->CurrentSubIntervalSum = 0;
        }
    }

    /**
     * Finish sub intervals to calculate SDANN
     */
    protected function finishSubIntervalsForSDANN(): void
    {
        if ($this->SubIntervals === []) {
            return;
        }

        $count = count($this->SubIntervals);
        $mean = array_sum($this->SubIntervals) / $count;
        $sum = 0;

        foreach ($this->SubIntervals as $x) {
            $sum += ($x - $mean) * ($x - $mean);
        }

        $this->SDANN = $count === 1 ? sqrt($sum) : sqrt($sum / ($count - 1));
    }

    /**
     * Calculate sdsd from mean of differences
     */
    protected function calculateSDSDfromMean(float $mean): void
    {
        $last = 0;
        $sum = 0;

        foreach ($this->Object->data() as $ms) {
            if ($last) {
                $x = abs($ms - $last);
                $sum += ($x - $mean) * ($x - $mean);
            }

            $last = $ms;
        }

        $this->SDSD = sqrt($sum / ($this->Object->num() - 1));
    }

    /**
     * Finish proportional statistics
     */
    protected function finishProportionStatistics(): void
    {
        $this->pNN50 = $this->NN50 / $this->Object->num();
        $this->pNN20 = $this->NN20 / $this->Object->num();
    }
}
