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
    /**
     * Distance (in x direction) between two points
     */
    public const int DISTANCE_BETWEEN_POINTS = 50;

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

        $this->SmoothingIndices = [0, count($this->ElevationData) - 1];
        $this->SmoothedData = $this->smoothPart($this->ElevationData);

        sort($this->SmoothingIndices);
    }

    /**
     * Smooth part of line
     * @param array<int, int|float|numeric-string|null> $data
     * @return array<int, int|float|numeric-string|null>
     */
    private function smoothPart(array $data, int $offset = 0): array
    {
        $maxDist = 0;
        $index = 0;
        $num = count($data);

        for ($i = 1; $i < ($num - 1); $i++) {
            $dist = $this->perpendicularDistance(
                self::DISTANCE_BETWEEN_POINTS * $i,
                ($data[$i] ?? 0) + 0,
                self::DISTANCE_BETWEEN_POINTS * 0,
                ($data[0] ?? 0) + 0,
                self::DISTANCE_BETWEEN_POINTS * ($num - 1),
                ($data[$num - 1] ?? 0) + 0
            );

            if ($dist > $maxDist) {
                $index = $i;
                $maxDist = $dist;
            }
        }

        if ($index > 0 && $maxDist > $this->Epsilon) {
            $this->SmoothingIndices[] = $offset + $index;

            $recResults1 = $this->smoothPart(array_slice($data, 0, $index + 1), $offset);
            $recResults2 = $this->smoothPart(array_slice($data, $index, $num - $index), $offset + $index);

            return array_merge(array_slice($recResults1, 0, count($recResults1) - 1), array_slice($recResults2, 0, count($recResults2)));
        }

        return [$data[0], $data[$num - 1]];
    }
}
