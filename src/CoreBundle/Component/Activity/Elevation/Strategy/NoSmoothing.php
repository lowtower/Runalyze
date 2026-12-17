<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Elevation\Strategy;

/**
 * Smoothing strategy: no smoothing
 *
 * @author Hannes Christiansen
 */
final class NoSmoothing extends AbstractStrategy
{
    public function runSmoothing(): void
    {
        $this->SmoothedData = $this->ElevationData;
        $this->SmoothingIndices = array_keys($this->SmoothedData);
    }
}
