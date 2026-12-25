<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\ElevationCorrection;

final readonly class StepwiseElevationProfileFixer
{
    public function __construct(
        private int $numberOfGroupedPoints = 5
    ) {}

    /**
     * Smooths the elevation profile if it is composed of constant groups.
     *
     * @param array<int, float|int|null> $elevations
     * @param array<int, float|int|null> $distances
     * @return array<int, float|int|null>
     */
    public function fixStepwiseElevations(array $elevations, array $distances = []): array
    {
        if (! $this->isProfileStepwise($elevations)) {
            return $elevations;
        }

        if ($distances === []) {
            $distances = range(0.0, count($elevations) - 1.0);
        }

        return $this->interpolateBetween($this->findMidpointsOfConstantParts($elevations), $elevations, $distances);
    }

    /**
     * @param array<int, float|int|null> $elevations
     */
    public function isProfileStepwise(array $elevations): bool
    {
        $num = count($elevations);

        for ($i = 1; $i < $num; ++$i) {
            if ($i % $this->numberOfGroupedPoints !== 0 && $elevations[$i] != $elevations[$i - 1]) {
                return false;
            }
        }

        return $num > $this->numberOfGroupedPoints;
    }

    /**
     * @param array<int, float|int|null> $elevations
     * @return list<int>
     */
    private function findMidpointsOfConstantParts(array $elevations): array
    {
        $midpoints = [];
        $lastDiffIndex = -1;
        $numElevations = count($elevations);
        $currentElevation = $elevations[0];

        for ($i = 1; $i < $numElevations - 1; ++$i) {
            if ($elevations[$i] != $currentElevation) {
                $midpoints[] = intdiv($lastDiffIndex + $i, 2);

                $lastDiffIndex = $i - 1;
                $currentElevation = $elevations[$i];
            }
        }

        if ($elevations[$numElevations - 1] == $elevations[$numElevations - 2]) {
            $midpoints[] = intdiv($lastDiffIndex + $numElevations - 1, 2);
        }

        return $midpoints;
    }

    /**
     * @param list<int> $midpoints
     * @param array<int, float|int|null> $elevations
     * @param array<int, float|int|null> $distances
     * @return array<int, float|int|null>
     */
    private function interpolateBetween(array $midpoints, array $elevations, array $distances): array
    {
        $numMidpoints = count($midpoints);

        for ($i = 0; $i < $numMidpoints - 1; ++$i) {
            $start = $midpoints[$i];
            $end = $midpoints[$i + 1];

            if ($distances[$end] == $distances[$start]) {
                continue;
            }

            for ($j = $start + 1; $j < $end; ++$j) {
                $partial = ($distances[$j] - $distances[$start]) / ($distances[$end] - $distances[$start]);
                $elevations[$j] = round((1.0 - $partial) * $elevations[$start] + $partial * $elevations[$end]);
            }
        }

        return $elevations;
    }
}
