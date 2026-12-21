<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation;

use Runalyze\Bundle\CoreBundle\Entity\Route;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Bundle\CoreBundle\Model\Trackdata\Climb\Climb;
use Runalyze\Bundle\CoreBundle\Model\Trackdata\Climb\ClimbProfile;
use Runalyze\Sports\ClimbQuantification\FietsIndex;
use Runalyze\Sports\ClimbScore\ClimbScore;

class ClimbScoreCalculator
{
    /**
     * @var float [m/m]
     */
    public const float CLIMB_GRADIENT_THRESHOLD = 0.02;

    /**
     * @var float [km]
     */
    public const float CLIMB_DISTANCE_THRESHOLD = 0.1;

    public function __construct(
        private readonly FietsIndex $fietsIndex,
        private readonly ClimbFinder $climbFinder
    ) {}

    public function calculateFor(Training $activity): ClimbScore
    {
        $score = new ClimbScore();

        $route = $activity->getRoute();
        $percentageFlat = $activity->getPercentageFlat();

        if ($route instanceof Route && $activity->hasTrackdata() && $percentageFlat !== null) {
            $score->setScoreFromClassifiedClimbs(
                $this->getFietsIndicesFor($activity),
                $route->getDistance(),
                $percentageFlat
            );
        }

        $activity->setClimbScore($score->getScore());

        return $score;
    }

    /**
     * @return float[]
     */
    protected function getFietsIndicesFor(Training $activity): array
    {
        $climbs = $this->climbFinder->findClimbsFor($activity);

        return array_map(function (Climb $climb): float {
            if ($climb->getGradient() < self::CLIMB_GRADIENT_THRESHOLD || $climb->getDistance() <= self::CLIMB_DISTANCE_THRESHOLD) {
                return 0.0;
            }

            $profile = $climb->getClimbProfile();
            $altitudeAtTop = $climb->getAltitudeAtTop() ?? 0;

            if ($profile instanceof ClimbProfile) {
                return $this->fietsIndex->getScoreForProfile($profile->getDistancesWithGradients(), $altitudeAtTop);
            }

            return $this->fietsIndex->getScoreFor($climb->getDistance(), $climb->getElevation(), $altitudeAtTop);
        }, $climbs->getElements());
    }
}
