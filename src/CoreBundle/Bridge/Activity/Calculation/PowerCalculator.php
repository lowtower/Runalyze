<?php

namespace Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation;

use Runalyze\Bundle\CoreBundle\Entity\Route as RouteEntity;
use Runalyze\Bundle\CoreBundle\Entity\Trackdata as TrackdataEntity;
use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Calculation\Power\Calculator;
use Runalyze\Model\Route;
use Runalyze\Model\Trackdata;

class PowerCalculator
{
    /**
     * @var float [kg]
     */
    protected float $AthleteWeight = 75.0;

    /**
     * @var float [kg]
     */
    protected float $BikeWeight = 0.0;

    protected Training $Activity;

    /**
     * @param float $athleteWeight [kg]
     * @param float $bikeWeight [kg]
     */
    public function calculateFor(Training $activity, float $athleteWeight = 75.0, float $bikeWeight = 0.0): void
    {
        $this->Activity = $activity;
        $this->AthleteWeight = $athleteWeight;
        $this->BikeWeight = $bikeWeight;

        if ($this->hasActivityPowerDataFromDevice()) {
            return;
        }

        $route = $activity->getRoute();
        $trackdata = $activity->getTrackdata();

        if (
            $this->isCyclingActivity()
            && $route instanceof RouteEntity
            && $route->hasElevations()
            && $trackdata instanceof TrackdataEntity
            && $trackdata->hasTime()
            && $trackdata->hasDistance()
        ) {
            [$powerData, $avgPower] = $this->calculatePower($route, $trackdata);

            $trackdata->setPower($powerData);
            $activity->setPower($avgPower);
            $activity->setPowerCalculated(true);
        } elseif ($this->Activity->isPowerCalculated() === true) {
            $this->setPowerValuesToNull($this->Activity);
        }
    }

    protected function hasActivityPowerDataFromDevice(): bool
    {
        return $this->Activity->isPowerCalculated() === false;
    }

    private function isCyclingActivity(): bool
    {
        return $this->Activity->hasSport()
            && $this->Activity->getSport()
                ->getInternalSport()
                ->isCycling();
    }

    protected function setPowerValuesToNull(Training $activity): void
    {
        $activity->setPower(null);
        $activity->setPowerCalculated(null);
    }

    /**
     * @return array{float[], int} [[power_1, ...], avgPower] [W]
     */
    private function calculatePower(RouteEntity $route, TrackdataEntity $trackdata): array
    {
        $calculator = new Calculator(
            new Trackdata\Entity([
                Trackdata\Entity::TIME => $trackdata->getTime(),
                Trackdata\Entity::DISTANCE => $trackdata->getDistance(),
            ]),
            new Route\Entity([
                Route\Entity::ELEVATIONS_CORRECTED => $route->getElevations(),
            ])
        );

        $calculator->calculate($this->AthleteWeight + $this->BikeWeight);

        return [
            $calculator->powerData(),
            $calculator->average(),
        ];
    }
}
