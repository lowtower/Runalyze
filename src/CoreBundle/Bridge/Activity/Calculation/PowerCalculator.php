<?php

namespace Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation;

use Runalyze\Bundle\CoreBundle\Entity\Training;
use Runalyze\Calculation\Power\Calculator;
use Runalyze\Model\Route;
use Runalyze\Model\Trackdata;
use Runalyze\Profile\Sport\AbstractSport;
use Runalyze\Translation\TranslatorRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

class PowerCalculator
{
    private readonly TranslatorInterface $translator;

    public function __construct(
        ?TranslatorInterface $translator = null
    ) {
        $this->translator = $translator ?? TranslatorRegistry::translator();
    }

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

        if ($this->canCalculatePower()) {
            [$powerData, $avgPower] = $this->calculatePower();

            $this->setPowerValues($this->Activity, $powerData, $avgPower);
        } elseif ($this->Activity->isPowerCalculated() === true) {
            $this->setPowerValuesToNull($this->Activity);
        }
    }

    protected function hasActivityPowerDataFromDevice(): bool
    {
        return $this->Activity->isPowerCalculated() === false;
    }

    protected function canCalculatePower(): bool
    {
        return
            $this->Activity->hasSport()
            && $this->canCalculatePowerForSport($this->Activity->getSport()->getInternalSport())
            && $this->canCalculatePowerForActivity($this->Activity)
        ;
    }

    protected function canCalculatePowerForSport(AbstractSport $sport): bool
    {
        return $sport->isCycling();
    }

    protected function canCalculatePowerForActivity(Training $activity): bool
    {
        return
            $activity->hasRoute()
            && $activity->getRoute()
                ->hasElevations()
            && $activity->hasTrackdata()
            && $activity->getTrackdata()
                ->hasTime()
            && $activity->getTrackdata()
                ->hasDistance()
        ;
    }

    protected function setPowerValuesToNull(Training $activity): void
    {
        $activity->setPower(null);
        $activity->setPowerCalculated(null);
    }

    /**
     * @param array $power [W]
     * @param ?int $avgPower [W]
     */
    protected function setPowerValues(Training $activity, array $power, ?int $avgPower): void
    {
        $activity->getTrackdata()
            ->setPower($power);

        $activity->setPower($avgPower);
        $activity->setPowerCalculated(true);
    }

    /**
     * @return array<int, int|mixed[]> [[power_1, ...], avgPower] [W]
     */
    protected function calculatePower(): array
    {
        $calculator = new Calculator(
            new Trackdata\Entity([
                Trackdata\Entity::TIME => $this->Activity->getTrackdata()->getTime(),
                Trackdata\Entity::DISTANCE => $this->Activity->getTrackdata()->getDistance(),
            ], $this->translator),
            new Route\Entity([
                Route\Entity::ELEVATIONS_CORRECTED => $this->Activity->getRoute()->getElevations(),
            ])
        );

        $calculator->calculate($this->AthleteWeight + $this->BikeWeight);

        return [
            $calculator->powerData(),
            $calculator->average(),
        ];
    }
}
