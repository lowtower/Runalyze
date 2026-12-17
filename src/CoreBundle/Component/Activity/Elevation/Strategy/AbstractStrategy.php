<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Elevation\Strategy;

/**
 * Abstract strategy to smooth elevation data for calculation.
 *
 * @author Hannes Christiansen
 */
abstract class AbstractStrategy
{
    /**
     * Distance (in x direction) between two points
     */
    public const int DISTANCE_BETWEEN_POINTS = 50;

    /**
     * @var array<int, int|float|numeric-string|null>
     */
    protected array $SmoothedData = [];

    /**
     * @var array<int, int>
     */
    protected array $SmoothingIndices = [];

    /**
     * @param array<int, int|float|numeric-string|null> $ElevationData
     */
    public function __construct(
        protected readonly array $ElevationData
    ) {}

    abstract public function runSmoothing(): void;

    /**
     * @return array<int, int|float|numeric-string|null>
     */
    final public function smoothedData(): array
    {
        return $this->SmoothedData;
    }

    /**
     * @return array<int, int>
     */
    final public function smoothingIndices(): array
    {
        return $this->SmoothingIndices;
    }

    /**
     * Perpendicular distance from point to line.
     */
    final protected function perpendicularDistance(float $pointX, float $pointY, float $line1x, float $line1y, float $line2x, float $line2y): float
    {
        if ($line2x === $line1x) {
            return abs($pointX - $line2x);
        }

        $slope = ($line2y - $line1y) / ($line2x - $line1x);
        $passThroughY = -$line1x * $slope + $line1y;

        return abs(($slope * $pointX) - $pointY + $passThroughY) / (sqrt($slope * $slope + 1));
    }
}
