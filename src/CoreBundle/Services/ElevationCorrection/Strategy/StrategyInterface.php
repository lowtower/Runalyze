<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\ElevationCorrection\Strategy;

interface StrategyInterface
{
    public function isPossible(): bool;

    /**
     * @param float[] $latitudes
     * @param float[] $longitudes
     *
     * @return array<int, int|null>|null altitude [m]
     */
    public function loadAltitudeData(array $latitudes, array $longitudes): ?array;
}
