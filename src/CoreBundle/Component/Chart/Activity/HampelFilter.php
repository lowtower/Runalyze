<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity;

use InvalidArgumentException;

/**
 * Replaces values that differ too much from the median of their neighbours by this median
 *
 * @see Pearson, R.K., Neuvo, Y., Astola, J. et al.: Generalized Hampel Filters,
 *      EURASIP J. Adv. Signal Process. (2016) 2016: 87, https://doi.org/10.1186/s13634-016-0383-6
 */
final readonly class HampelFilter
{
    private const float STANDARD_DEVIATION_PER_MEDIAN_DEVIATION = 1.4826;

    /**
     * @param int $neighbours number of values to consider on each side
     * @param float $threshold allowed difference to the median in standard deviations
     *
     * @throws InvalidArgumentException if there are no neighbours to compare with
     */
    public function __construct(
        private int $neighbours = 3,
        private float $threshold = 3.0
    ) {
        if ($neighbours < 1) {
            throw new InvalidArgumentException('The number of neighbours must be positive.');
        }
    }

    /**
     * @param list<float|null> $values
     * @return list<float|null>
     */
    public function filter(array $values): array
    {
        $indices = array_keys(array_filter($values, static fn (?float $value): bool => $value !== null));
        $known = array_values(array_filter($values, static fn (?float $value): bool => $value !== null));
        $result = $values;

        foreach ($known as $position => $value) {
            $start = max(0, $position - $this->neighbours);
            $window = array_slice($known, $start, $position + $this->neighbours - $start + 1);
            $median = $this->median($window);
            $deviation = self::STANDARD_DEVIATION_PER_MEDIAN_DEVIATION * $this->median(
                array_map(static fn (float $neighbour): float => abs($neighbour - $median), $window)
            );

            if (abs($value - $median) > $this->threshold * $deviation) {
                $result[$indices[$position]] = $median;
            }
        }

        return array_values($result);
    }

    /**
     * @param list<float> $values
     */
    private function median(array $values): float
    {
        sort($values, SORT_NUMERIC);
        $middle = intdiv(count($values), 2);

        return count($values) % 2 === 1 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
    }
}
