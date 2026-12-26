<?php

declare(strict_types=1);

namespace App\Component\Activity;

use App\Component\Account\Athlete;
use App\Component\Configuration\ActivityPlotSettings;
use App\Component\Configuration\Parameter\ActivityRoutePrivacy;
use App\Component\Configuration\Parameter\DistanceUnitSystem;
use App\Component\Configuration\Parameter\ElevationMethod;
use App\Component\Configuration\Parameter\EnergyUnit;
use App\Component\Configuration\Parameter\HeartRateUnit;
use App\Component\Configuration\Parameter\TemperatureUnit;
use App\Component\Configuration\Parameter\WeekStart;
use App\Component\Configuration\RunalyzeConfigurationList;
use App\Component\Map\ActivityMapSettings;

final readonly class AccountActivityViewSettings implements ActivityPresentationSettings
{
    public function __construct(
        private RunalyzeConfigurationList $configuration
    ) {}

    public function configuration(): RunalyzeConfigurationList
    {
        return $this->configuration;
    }

    public function plotSettings(): ActivityPlotSettings
    {
        return $this->configuration->getActivityView();
    }

    public function mapSettings(): ActivityMapSettings
    {
        return ActivityMapSettings::fromConfiguration($this->configuration);
    }

    public function routePrivacy(): ActivityRoutePrivacy
    {
        return $this->configuration->getPrivacy()->getRoutePrivacy();
    }

    public function distanceDecimals(): int
    {
        return $this->configuration->getActivityView()->getDecimals();
    }

    public function distanceUnitSystem(): DistanceUnitSystem
    {
        return $this->configuration->getGeneral()->getDistanceUnitSystem();
    }

    public function energyUnit(): EnergyUnit
    {
        return $this->configuration->getGeneral()->getEnergyUnit();
    }

    public function heartRateUnit(): HeartRateUnit
    {
        return $this->configuration->getGeneral()->getHeartRateUnit();
    }

    public function temperatureUnit(): TemperatureUnit
    {
        return $this->configuration->getGeneral()->getTemperatureUnit();
    }

    public function weekStart(): WeekStart
    {
        return $this->configuration->getGeneral()->getWeekStart();
    }

    public function runningSport(): int
    {
        return $this->configuration->getGeneral()->getRunningSport();
    }

    public function athlete(): Athlete
    {
        return new Athlete(maximalHR: $this->configuration->getMaximalHeartRate(), restingHR: $this->configuration->getRestingHeartRate());
    }

    public function isAutomaticElevationCorrectionActivated(): bool
    {
        return $this->configuration->getActivityForm()->isAutomaticElevationCorrectionActivated();
    }

    public function elevationCalculationMethod(): ElevationMethod
    {
        return $this->configuration->getActivityView()->getElevationCalculationMethod();
    }

    public function elevationCalculationThreshold(): int
    {
        return $this->configuration->getActivityView()->getElevationCalculationThreshold();
    }

    public function additionalDistancePerPositiveElevation(): int
    {
        return $this->configuration->getVO2max()->getAdditionalDistancePerPositiveElevation();
    }

    public function additionalDistancePerNegativeElevation(): int
    {
        return $this->configuration->getVO2max()->getAdditionalDistancePerNegativeElevation();
    }

    public function useElevationCorrection(): bool
    {
        return $this->configuration->useVO2maxCorrectionForElevation();
    }

    public function vo2maxCorrectionFactor(): float
    {
        return $this->configuration->getVO2maxCorrectionFactor();
    }

    public function vo2maxIconCorrectionFactor(): float
    {
        return $this->vo2maxCorrectionFactor();
    }

    public function currentVO2maxShape(): float
    {
        return $this->configuration->getCurrentVO2maxShape();
    }
}
