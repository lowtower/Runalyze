<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation;

/**
 * Climb score based on the Fiets index, from 0.0 to 10.0
 *
 * CS = 2.0 * log2(0.5 + (1.0 + S) * (1 - p^2))
 *      with S = SUM(Fiets | gradient >= 0.02) / max(1.0, sqrt(distance [km] / 20))
 *       and p = percentage flat
 */
final readonly class ClimbScore
{
    /**
     * @param float[] $fietsIndices of all climbs with a gradient of at least 0.02
     * @param float $totalDistance [km]
     * @param float $percentageFlat [0.00 .. 1.00]
     */
    public function calculate(array $fietsIndices, float $totalDistance, float $percentageFlat): float
    {
        $sumOfClimbs = array_sum($fietsIndices) / max(1.0, sqrt($totalDistance / 20));
        $compensationForFlatParts = min(1.0, max(0.0, 1.0 - $percentageFlat * $percentageFlat));

        return min(10.0, max(0.0, 2.0 * log(0.5 + (1.0 + $sumOfClimbs) * $compensationForFlatParts, 2.0)));
    }
}
