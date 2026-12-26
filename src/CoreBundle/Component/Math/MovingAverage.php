<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Math;

final class MovingAverage
{
    /**
     * Average of all values up to each point
     *
     * @see https://en.wikipedia.org/wiki/Moving_average#Cumulative_average
     *
     * @param array<int, float|int|numeric-string|null> $values
     * @param array<int, float|int|numeric-string|null> $index ascending positions of the values, e.g. distances. Values are equidistant if it is empty.
     * @return list<float>
     * @throws \InvalidArgumentException
     */
    public static function cumulative(array $values, array $index = []): array
    {
        if ($index !== [] && count($index) !== count($values)) {
            throw new \InvalidArgumentException('Index data must be of same length as provided data.');
        }

        $averages = [];
        $average = 0.0;
        $previous = 0.0;

        foreach (array_values($values) as $i => $value) {
            $current = $index === [] ? $i + 1.0 : (float) $index[$i];
            $average = $current > 0.0 ? ($average * $previous + (float) $value * ($current - $previous)) / $current : 0.0;
            $averages[] = $average;
            $previous = $current;
        }

        return $averages;
    }

    /**
     * Average of each value and its neighbours. The first and last value are repeated beyond the ends.
     *
     * @param array<int, float|int|numeric-string|null> $values
     * @param int $radius number of neighbours on each side
     * @return list<float>
     */
    public static function centered(array $values, int $radius): array
    {
        $values = array_map(floatval(...), array_values($values));
        $last = count($values) - 1;
        $averages = [];

        foreach (array_keys($values) as $i) {
            $sum = 0.0;

            for ($j = $i - $radius; $j <= $i + $radius; ++$j) {
                $sum += $values[max(0, min($last, $j))];
            }

            $averages[] = $sum / (2 * $radius + 1);
        }

        return $averages;
    }
}
