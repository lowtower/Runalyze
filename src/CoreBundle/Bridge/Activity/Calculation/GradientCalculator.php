<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation;

use Runalyze\Bundle\CoreBundle\Component\Math\MovingAverage;
use Runalyze\Bundle\CoreBundle\Entity\Route;
use Runalyze\Bundle\CoreBundle\Entity\Trackdata;

final class GradientCalculator
{
    /**
     * Number of points on each side that are used to smooth the elevation
     */
    private const int SMOOTHING_RADIUS = 10;

    /**
     * Larger values are measurement errors, 100 % are about 45 degrees
     */
    private const float MAXIMUM = 100.0;

    public function calculateFor(Trackdata $trackData, Route $route): void
    {
        $elevations = $route->getElevations();
        $distances = $trackData->getDistance();

        if ($elevations === null || $distances === null || $distances === []) {
            $trackData->setGradient();

            return;
        }

        $trackData->setGradient($this->calculate($elevations, $distances));
    }

    /**
     * @param array<int, float|int|numeric-string|null> $elevations [m]
     * @param array<int, float|int|numeric-string|null> $distances [km]
     * @return list<float> [%]
     * @throws \InvalidArgumentException
     */
    public function calculate(array $elevations, array $distances, int $smoothingRadius = self::SMOOTHING_RADIUS): array
    {
        if (count($elevations) !== count($distances)) {
            throw new \InvalidArgumentException('Input arrays must be of same size.');
        }

        $elevations = MovingAverage::centered($this->interpolateMissingElevations($elevations, $distances), $smoothingRadius);
        $gradients = [];

        for ($i = 1, $num = count($elevations); $i < $num; ++$i) {
            $distance = 1000 * ((float) $distances[$i] - (float) $distances[$i - 1]);
            $gradients[] = $distance > 0.0
                ? max(-self::MAXIMUM, min(self::MAXIMUM, 100 * ($elevations[$i] - $elevations[$i - 1]) / $distance))
                : $gradients[$i - 2] ?? 0.0;
        }

        return $elevations === [] ? [] : [$gradients[0] ?? 0.0, ...$gradients];
    }

    /**
     * Gaps are interpolated linearly by distance. Gaps at the start or end use the nearest known elevation.
     *
     * @param array<int, float|int|numeric-string|null> $elevations
     * @param array<int, float|int|numeric-string|null> $distances
     * @return array<int, float|int|numeric-string>
     */
    private function interpolateMissingElevations(array $elevations, array $distances): array
    {
        $known = array_filter($elevations, static fn (float|int|string|null $elevation): bool => $elevation !== null);

        if ($known === []) {
            return array_fill(0, count($elevations), 0);
        }

        if (count($known) === count($elevations)) {
            return $known;
        }

        $interpolated = [];
        $previousIndex = array_key_first($known);

        foreach (array_keys($known) as $nextIndex) {
            for ($index = count($interpolated); $index < $nextIndex; ++$index) {
                $interpolated[] = $this->interpolateElevation($index, $previousIndex, $nextIndex, $known, $distances);
            }

            $interpolated[] = $known[$nextIndex];
            $previousIndex = $nextIndex;
        }

        return array_pad($interpolated, count($elevations), $known[$previousIndex]);
    }

    /**
     * @param array<int, float|int|numeric-string> $known
     * @param array<int, float|int|numeric-string|null> $distances
     */
    private function interpolateElevation(int $index, int $previousIndex, int $nextIndex, array $known, array $distances): float
    {
        $start = (float) $known[$previousIndex];
        $segment = (float) $distances[$nextIndex] - (float) $distances[$previousIndex];

        if ($distances[$index] === null || $segment <= 0.0) {
            return $start;
        }

        $fraction = ((float) $distances[$index] - (float) $distances[$previousIndex]) / $segment;

        return $start + $fraction * ((float) $known[$nextIndex] - $start);
    }
}
