<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation;

use InvalidArgumentException;

/**
 * Finds the points that are needed to describe a line with a limited deviation
 *
 * @see https://en.wikipedia.org/wiki/Ramer%E2%80%93Douglas%E2%80%93Peucker_algorithm
 */
final readonly class RamerDouglasPeucker
{
    /**
     * @param list<float|int> $x
     * @param list<float|int> $y
     * @param float $epsilon distance that a point may have to the reduced line
     * @return list<int> indices of the points to keep
     *
     * @throws InvalidArgumentException if there are no points or if the coordinates do not belong together
     */
    public function reduce(array $x, array $y, float $epsilon): array
    {
        if ($x === []) {
            throw new InvalidArgumentException('Arrays must not be empty.');
        }

        if (count($x) !== count($y)) {
            throw new InvalidArgumentException('Arrays must be of same size.');
        }

        $lastIndex = count($x) - 1;
        $indices = [0, $lastIndex];
        $sections = [[0, $lastIndex]];

        while (($section = array_pop($sections)) !== null) {
            [$start, $end] = $section;
            [$distance, $index] = $this->findFarthestPoint($x, $y, $start, $end);

            if ($distance > $epsilon) {
                $indices[] = $index;
                $sections[] = [$start, $index];
                $sections[] = [$index, $end];
            }
        }

        sort($indices);

        return $indices;
    }

    /**
     * @param list<float|int> $x
     * @param list<float|int> $y
     * @return array{float, int} distance and index
     */
    private function findFarthestPoint(array $x, array $y, int $start, int $end): array
    {
        $deltaX = $x[$end] - $x[$start];
        $deltaY = $y[$end] - $y[$start];
        $squaredLength = $deltaX * $deltaX + $deltaY * $deltaY;
        $maximalSquaredDistance = 0.0;
        $farthestIndex = $start;

        for ($i = $start + 1; $i < $end; ++$i) {
            $pointX = $x[$i] - $x[$start];
            $pointY = $y[$i] - $y[$start];

            if ($squaredLength > 0) {
                $position = min(1, max(0, ($pointX * $deltaX + $pointY * $deltaY) / $squaredLength));
                $pointX -= $position * $deltaX;
                $pointY -= $position * $deltaY;
            }

            $squaredDistance = $pointX * $pointX + $pointY * $pointY;

            if ($squaredDistance > $maximalSquaredDistance) {
                $maximalSquaredDistance = $squaredDistance;
                $farthestIndex = $i;
            }
        }

        return [sqrt($maximalSquaredDistance), $farthestIndex];
    }
}
