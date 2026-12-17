<?php

namespace Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation;

use Runalyze\Bundle\CoreBundle\Component\Activity\ElevationDistanceModifier;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Sports\Running\VO2max\Estimation\DanielsGilbertFormula;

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

    /**
     * @var DanielsGilbertFormula
     */
    protected $EstimationFormula;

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
        $duration = $this->Activity->getS();
        $distance = $distance ?: $this->Activity->getDistance();
        $heartRateInPercent = $this->Activity->getPulseAvg() / $this->HeartRateMaximum;

        if ($heartRateInPercent <= 0.0 || $duration == 0) {
            return 0.0;
        }

        $speedReallyAchieved = 60.0 * 1000.0 * $distance / $duration;
        $percentageEstimateByHR = $this->getExpectedPercentageOfVO2maxAt($heartRateInPercent);
        $speedEstimateAt100Percent = $speedReallyAchieved / $percentageEstimateByHR;

        return $this->EstimationFormula->estimateFromVelocity($speedEstimateAt100Percent);
    }

    /**
     * @return float [ml/kg/min]
     */
    protected function estimateVO2maxByHeartRateWithElevation(): float
    {
        $elevationUp = $this->Activity->getElevation();
        $elevationDown = $elevationUp;

        if ($this->Activity->hasRoute()) {
            if ($this->Activity->getRoute()->getElevationUp() > 0 || $this->Activity->getRoute()->getElevationDown() > 0) {
                $elevationUp = $this->Activity->getRoute()
                    ->getElevationUp();
                $elevationDown = $this->Activity->getRoute()
                    ->getElevationDown();
            } elseif ($this->Activity->getRoute()->getElevation() > 0) {
                $elevationUp = $this->Activity->getRoute()
                    ->getElevation();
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

    /**
     * Expected % of VO2max at given heart rate
     *
     * This formula is derived via regression from respective tables.
     *
     * @param float $heartRateInPercent in [0.0, 1.0]
     *
     * @return float in [0.0, 1.0]
     */
    protected function getExpectedPercentageOfVO2maxAt(float $heartRateInPercent): float
    {
        return exp(($heartRateInPercent - 1.00466) / 0.68725);
    }
}
