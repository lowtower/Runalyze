<?php

namespace Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation;

use Runalyze\Bundle\CoreBundle\Component\Activity\ElevationDistanceModifier;
use Runalyze\Bundle\CoreBundle\Component\Running\DanielsGilbertFormula;
use Runalyze\Bundle\CoreBundle\Entity\Route;
use Runalyze\Bundle\CoreBundle\Entity\Training;

class VO2maxCalculator
{
    protected Training $Activity;

    /**
     * @var int [bpm]
     */
    protected int $HeartRateMaximum;

    /**
     * @var int [m]
     */
    protected int $CorrectionForPositiveElevation;

    /**
     * @var int [m]
     */
    protected int $CorrectionForNegativeElevation;

    protected DanielsGilbertFormula $EstimationFormula;

    /**
     * @param int $heartRateMaximum [bpm]
     * @param int $correctionForPositiveElevation [m]
     * @param int $correctionForNegativeElevation [m]
     */
    public function calculateFor(
        Training $activity,
        int $heartRateMaximum,
        int $correctionForPositiveElevation,
        int $correctionForNegativeElevation
    ): void {
        $this->Activity = $activity;
        $this->HeartRateMaximum = $heartRateMaximum;
        $this->CorrectionForPositiveElevation = $correctionForPositiveElevation;
        $this->CorrectionForNegativeElevation = $correctionForNegativeElevation;
        $this->EstimationFormula = new DanielsGilbertFormula();

        $this->Activity->setVO2maxByTime($this->estimateVO2maxByTime());
        $this->Activity->setVO2max($this->estimateVO2maxByHeartRate());
        $this->Activity->setVO2maxWithElevation($this->estimateVO2maxByHeartRateWithElevation());
    }

    /**
     * @return float [ml/kg/min]
     */
    protected function estimateVO2maxByTime(): float
    {
        return $this->EstimationFormula->estimateFromRaceResult($this->Activity->getDistance(), (int) $this->Activity->getS());
    }

    /**
     * @param ?float $distance [km]
     * @return float [ml/kg/min]
     */
    protected function estimateVO2maxByHeartRate(?float $distance = null): float
    {
        return $this->EstimationFormula->estimateFromHeartRate(
            $distance ?: $this->Activity->getDistance(),
            $this->Activity->getS(),
            $this->Activity->getPulseAvg() / $this->HeartRateMaximum
        );
    }

    /**
     * @return float [ml/kg/min]
     */
    protected function estimateVO2maxByHeartRateWithElevation(): float
    {
        $elevationUp = $this->Activity->getElevation();
        $elevationDown = $elevationUp;

        $route = $this->Activity->getRoute();

        if ($route instanceof Route) {
            if ($route->getElevationUp() > 0 || $route->getElevationDown() > 0) {
                $elevationUp = $route->getElevationUp();
                $elevationDown = $route->getElevationDown();
            } elseif ($route->getElevation() > 0) {
                $elevationUp = $route->getElevation();
                $elevationDown = $elevationUp;
            }
        }

        return $this->estimateVO2maxByHeartRateWithElevationFor($elevationUp, $elevationDown);
    }

    /**
     * @param ?int $up [m]
     * @param ?int $down [m]
     * @return float [ml/kg/min]
     */
    protected function estimateVO2maxByHeartRateWithElevationFor(?int $up, ?int $down): float
    {
        $modifier = new ElevationDistanceModifier(
            $this->Activity->getDistance(),
            $up,
            $down,
            $this->CorrectionForPositiveElevation,
            $this->CorrectionForNegativeElevation
        );

        return $this->estimateVO2maxByHeartRate($modifier->correctedDistance());
    }
}
