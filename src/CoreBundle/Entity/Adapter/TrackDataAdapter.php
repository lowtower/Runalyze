<?php

namespace Runalyze\Bundle\CoreBundle\Entity\Adapter;

use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\GradientCalculator;
use Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation\PaceCalculator;
use Runalyze\Bundle\CoreBundle\Entity\Route;
use Runalyze\Bundle\CoreBundle\Entity\Trackdata;
use Runalyze\Calculation\Math\MovingAverage\Kernel\Uniform;
use Runalyze\Sports\Running\GradeAdjustedPace\Algorithm\Minetti;

class TrackDataAdapter
{
    public function __construct(
        protected Trackdata $TrackData
    ) {}

    public function calculatePace(): void
    {
        $calculator = new PaceCalculator();
        $calculator->calculateFor($this->TrackData);
    }

    public function calculateGradient(): void
    {
        $route = $this->TrackData->getActivity()?->getRoute();

        if ($route instanceof Route) {
            $calculator = new GradientCalculator();
            $calculator->calculateFor($this->TrackData, $route, new Uniform(20));
        } else {
            $this->TrackData->setGradient();
        }
    }

    public function calculateGradeAdjustedPace(): void
    {
        $this->TrackData->setGradeAdjustedPace();

        if ($this->TrackData->hasPace()) {
            $pace = $this->TrackData->getPace();
            $gradient = $this->TrackData->getGradient();

            if ($pace !== null && $gradient !== null) {
                $algorithm = new Minetti();
                $gradeAdjustedPace = $pace;

                foreach (array_keys($gradeAdjustedPace) as $i) {
                    $gradeAdjustedPace[$i] *= $algorithm->getTimeFactor($gradient[$i] / 100.0);
                }

                $this->TrackData->setGradeAdjustedPace($gradeAdjustedPace);
            }
        }
    }

    public function calculateStrideLength(): void
    {
        $pace = $this->TrackData->hasStrideLength() ? $this->TrackData->getPace() : null;

        if ($pace === null) {
            $this->TrackData->setStrideLength();

            return;
        }

        $cadence = $this->TrackData->getCadence();
        $strideLength = [];

        foreach ($pace as $i => $secondsPerKilometer) {
            $stepsPerMinute = 2 * ($cadence[$i] ?? 0);

            $strideLength[] = ($stepsPerMinute > 0 && $secondsPerKilometer > 0)
                ? (int) round(1000 * 100 / ($stepsPerMinute * $secondsPerKilometer / 60))
                : 0;
        }

        $this->TrackData->setStrideLength($strideLength);
    }

    public function calculateVerticalRatio(): void
    {
        $oscillation = $this->TrackData->hasVerticalRatio() ? $this->TrackData->getVerticalOscillation() : null;

        if ($oscillation === null) {
            $this->TrackData->setVerticalRatio();

            return;
        }

        $strideLength = $this->TrackData->getStrideLength();
        $verticalRatio = [];

        foreach ($oscillation as $i => $value) {
            $length = $strideLength[$i] ?? 0;

            $verticalRatio[] = $length > 0 ? (int) round(100 * $value / $length) : 0;
        }

        $this->TrackData->setVerticalRatio($verticalRatio);
    }

    public function getSmoothPace(): void
    {
        // TODO
    }

    public function getSmoothGradient(): void
    {
        // TODO
    }
}
