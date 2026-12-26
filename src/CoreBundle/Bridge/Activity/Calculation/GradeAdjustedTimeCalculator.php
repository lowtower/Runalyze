<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation;

use Runalyze\Sports\Running\GradeAdjustedPace\Algorithm\Minetti;

/**
 * Time that the same effort would take for the same distance on a flat course. This is only valid for running.
 *
 * @see https://journals.physiology.org/doi/full/10.1152/japplphysiol.01177.2001
 */
final class GradeAdjustedTimeCalculator
{
    /**
     * @param array<int, float|int|numeric-string|null> $times [s]
     * @param array<int, float|int> $gradients [%]
     * @return float [s]
     */
    public function calculate(array $times, array $gradients): float
    {
        $algorithm = new Minetti();
        $adjustedTime = 0.0;

        for ($i = 1, $num = count($times); $i < $num; ++$i) {
            $adjustedTime += ($times[$i] - $times[$i - 1]) * $algorithm->getTimeFactor($gradients[$i] / 100.0);
        }

        return $adjustedTime;
    }
}
