<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Elevation\Strategy;

/**
 * Simplify an elevation profile with a moving perpendicular tolerance corridor.
 *
 * @see https://psimpl.sourceforge.net/reumann-witkam.html
 */
final class ReumannWitkam extends AbstractStrategy
{
    private float $epsilon;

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
        $this->epsilon = max(0.0, $epsilon);
    }

    public function runSmoothing(): void
    {
        $count = count($this->ElevationData);

        if ($count < 3) {
            $this->SmoothedData = $this->ElevationData;
            $this->SmoothingIndices = array_keys($this->ElevationData);

            return;
        }

        $start = 0;
        $this->SmoothedData = [$this->ElevationData[0]];
        $this->SmoothingIndices = [0];

        for ($i = 2; $i < $count; ++$i) {
            $distance = $this->perpendicularDistance(
                self::DISTANCE_BETWEEN_POINTS * ($i - $start),
                ($this->ElevationData[$i] ?? 0) + 0,
                0,
                ($this->ElevationData[$start] ?? 0) + 0,
                self::DISTANCE_BETWEEN_POINTS,
                ($this->ElevationData[$start + 1] ?? 0) + 0
            );

            if ($distance > $this->epsilon) {
                $start = $i - 1;
                $this->SmoothedData[] = $this->ElevationData[$start];
                $this->SmoothingIndices[] = $start;
            }
        }

        $this->SmoothedData[] = $this->ElevationData[$count - 1];
        $this->SmoothingIndices[] = $count - 1;
    }
}
