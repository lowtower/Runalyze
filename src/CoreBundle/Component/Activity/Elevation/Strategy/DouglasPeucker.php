<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Elevation\Strategy;

/**
 * Smoothing strategy: Douglas-Peucker
 *
 * @author Hannes Christiansen
 * @see http://en.wikipedia.org/wiki/Ramer%E2%80%93Douglas%E2%80%93Peucker_algorithm
 */
final class DouglasPeucker extends AbstractStrategy
{
    private float $Epsilon;

    /**
     * @param array<int, int|float|numeric-string|null> $elevation
     */
    public function __construct(array $elevation, float $epsilon = 0.0)
    {
        parent::__construct($elevation);

        $this->setEpsilon($epsilon);
    }

    public function setEpsilon(float $epsilon): void
    {
        $this->Epsilon = $epsilon;
    }

    public function runSmoothing(): void
    {
        if (count($this->ElevationData) < 2) {
            $this->SmoothedData = $this->ElevationData;
            $this->SmoothingIndices = array_keys($this->ElevationData);

            return;
        }

        $this->SmoothingIndices = $this->indicesToKeep();
        $this->SmoothedData = array_map(fn (int $index): int|float|string|null => $this->ElevationData[$index], $this->SmoothingIndices);
    }

    /**
     * Function calls and copied sections are avoided, because long activities contain many thousand points.
     *
     * @return list<int>
     */
    private function indicesToKeep(): array
    {
        $elevations = array_map(static fn (int|float|string|null $elevation): int|float => ($elevation ?? 0) + 0, $this->ElevationData);
        $lastIndex = count($elevations) - 1;
        $indices = [0, $lastIndex];
        $sections = [[0, $lastIndex]];

        while (($section = array_pop($sections)) !== null) {
            [$start, $end] = $section;
            $startElevation = $elevations[$start];
            $slope = ($elevations[$end] - $startElevation) / (self::DISTANCE_BETWEEN_POINTS * ($end - $start));
            $length = sqrt($slope * $slope + 1);
            $maximalDistance = 0;
            $farthestIndex = $start;

            for ($i = $start + 1; $i < $end; ++$i) {
                $distance = abs($slope * (self::DISTANCE_BETWEEN_POINTS * ($i - $start)) - $elevations[$i] + $startElevation) / $length;

                if ($distance > $maximalDistance) {
                    $farthestIndex = $i;
                    $maximalDistance = $distance;
                }
            }

            if ($farthestIndex > $start && $maximalDistance > $this->Epsilon) {
                $indices[] = $farthestIndex;
                $sections[] = [$start, $farthestIndex];
                $sections[] = [$farthestIndex, $end];
            }
        }

        sort($indices);

        return $indices;
    }
}
