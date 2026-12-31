<?php

declare(strict_types=1);

namespace App\Services\RouteNameEvaluation;

/**
 * Reduces a GPS track with the Douglas-Peucker algorithm.
 * The distance is measured to the segment and not to the infinite line, because
 * otherwise a course that returns on the same way would collapse to its end points.
 */
final readonly class TrackSimplifier
{
    private const float METERS_PER_DEGREE = 111195.0;

    /**
     * The tolerance is doubled until the track has at most $maxPoints points.
     *
     * @param list<array{float, float}> $points latitude and longitude
     * @param float $tolerance [m]
     *
     * @return list<array{float, float}>
     */
    public function simplify(array $points, float $tolerance, int $maxPoints): array
    {
        $simplified = $this->reduce($points, $tolerance);

        while (count($simplified) > max(2, $maxPoints)) {
            $tolerance *= 2;
            $simplified = $this->reduce($points, $tolerance);
        }

        return $simplified;
    }

    /**
     * @param list<array{float, float}> $points
     *
     * @return list<array{float, float}>
     */
    private function reduce(array $points, float $tolerance): array
    {
        $last = count($points) - 1;
        if ($last < 2) {
            return $points;
        }

        $kept = [
            0 => true,
            $last => true,
        ];
        $sections = [[0, $last]];

        while ($sections !== []) {
            [$start, $end] = array_pop($sections);
            $farthest = $start;
            $maxDistance = $tolerance;

            for ($i = $start + 1; $i < $end; ++$i) {
                $distance = $this->distanceToSegment($points[$i], $points[$start], $points[$end]);
                if ($distance > $maxDistance) {
                    $maxDistance = $distance;
                    $farthest = $i;
                }
            }

            if ($farthest !== $start) {
                $kept[$farthest] = true;
                $sections[] = [$start, $farthest];
                $sections[] = [$farthest, $end];
            }
        }

        return array_values(array_intersect_key($points, $kept));
    }

    /**
     * @param array{float, float} $point
     * @param array{float, float} $start
     * @param array{float, float} $end
     *
     * @return float [m]
     */
    private function distanceToSegment(array $point, array $start, array $end): float
    {
        $metersPerLongitude = self::METERS_PER_DEGREE * cos(deg2rad($start[0]));
        $endX = ($end[1] - $start[1]) * $metersPerLongitude;
        $endY = ($end[0] - $start[0]) * self::METERS_PER_DEGREE;
        $x = ($point[1] - $start[1]) * $metersPerLongitude;
        $y = ($point[0] - $start[0]) * self::METERS_PER_DEGREE;

        $squaredLength = $endX ** 2 + $endY ** 2;
        $fraction = $squaredLength > 0.0 ? max(0.0, min(1.0, ($x * $endX + $y * $endY) / $squaredLength)) : 0.0;

        return hypot($x - $fraction * $endX, $y - $fraction * $endY);
    }
}
