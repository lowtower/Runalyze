<?php

namespace Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation;

use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Model\Trackdata\Climb\ClimbProfile;

class FlatOrHillyAnalyzer
{
    public const float DEFAULT_GRADIENT_THRESHOLD = 0.02;

    public function calculatePercentageHillyFor(Training $activity, float $threshold = self::DEFAULT_GRADIENT_THRESHOLD): ?float
    {
        $percentageFlat = null;

        $distances = $activity->getTrackdata()?->getDistance();
        $elevations = $activity->getRoute()?->getElevations();

        if ($distances !== null && $elevations !== null && $elevations !== []) {
            $percentageFlat = $this->calculatePercentageFlatForArrays($distances, $elevations, $threshold);
        }

        $activity->setPercentageHilly($percentageFlat !== null ? 1.0 - $percentageFlat : null);

        return $percentageFlat;
    }

    /**
     * @param array<int, int|float|null> $distances [km]
     * @param array<int, int|float|null> $elevations [m]
     */
    public function calculatePercentageFlatForArrays(array $distances, array $elevations, float $threshold = self::DEFAULT_GRADIENT_THRESHOLD): ?float
    {
        if ($distances === []) {
            return null;
        }

        $distanceFlat = 0.0;
        $distanceHilly = 0.0;
        $distancesWithGradients = ClimbProfile::getClimbProfileFor($distances, $elevations)->getDistancesWithGradients();

        foreach ($distancesWithGradients as $data) {
            if ($data[1] >= $threshold || $data[1] < -$threshold) {
                $distanceHilly += $data[0];
            } else {
                $distanceFlat += $data[0];
            }
        }

        return $distanceFlat === 0.0 ? 0.0 : $distanceFlat / ($distanceFlat + $distanceHilly);
    }
}
