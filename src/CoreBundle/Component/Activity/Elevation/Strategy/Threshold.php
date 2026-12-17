<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Elevation\Strategy;

/**
 * Smoothing strategy: Threshold
 *
 * @author Hannes Christiansen
 */
final class Threshold extends AbstractStrategy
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

        $i = 0;
        $max = count($this->ElevationData);
        $this->SmoothedData = [$this->ElevationData[0]];
        $this->SmoothingIndices = [0];

        while ($i + 1 < $max) {
            $lastPoint = end($this->SmoothedData);

            // Due to performance reasons this is not clean code
            if (
                (abs(($lastPoint ?? 0) - ($this->ElevationData[$i] ?? 0)) > $this->Epsilon)
                && (
                    ($this->ElevationData[$i] > $lastPoint && $this->ElevationData[$i + 1] <= $this->ElevationData[$i])
                    || ($this->ElevationData[$i] < $lastPoint && $this->ElevationData[$i + 1] >= $this->ElevationData[$i])
                )
            ) {
                $this->SmoothingIndices[] = $i;
                $this->SmoothedData[] = $this->ElevationData[$i];
            }

            $i++;
        }

        $this->SmoothingIndices[] = $i;
        $this->SmoothedData[] = $this->ElevationData[$i];
    }
}
