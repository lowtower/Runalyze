<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Tool;

final class RunningDynamics
{
    /**
     * @param array<int, float|int|numeric-string|null> $times [s]
     * @param array<int, float|int|numeric-string|null> $distances [km]
     * @param array<int, float|int|numeric-string|null> $cadences [strides per minute]
     * @return list<float|int> [cm], 0 for points without cadence or duration
     */
    public static function strideLengths(array $times, array $distances, array $cadences): array
    {
        $strideLengths = [];
        $previousTime = 0;
        $previousDistance = 0;

        foreach ($times as $i => $time) {
            $cadence = $cadences[$i] ?? 0;
            $strideLengths[] = $cadence > 0 && $time > $previousTime
                ? round(($distances[$i] - $previousDistance) * 1000 * 100 / ($cadence * 2 / 60 * ($time - $previousTime)))
                : 0;
            $previousTime = $time;
            $previousDistance = $distances[$i];
        }

        return $strideLengths;
    }

    /**
     * @param array<int, float|int|numeric-string|null> $verticalOscillations [mm]
     * @param array<int, float|int|numeric-string|null> $strideLengths [cm]
     * @return list<float|null> [‰], null for points without oscillation or stride length
     */
    public static function verticalRatios(array $verticalOscillations, array $strideLengths): array
    {
        return array_map(
            static fn (float|int|string|null $oscillation, float|int|string|null $strideLength): ?float => is_numeric($oscillation) && $strideLength > 0
                ? round(100 * $oscillation / $strideLength)
                : null,
            array_values($verticalOscillations),
            array_values($strideLengths)
        );
    }
}
