<?php

declare(strict_types=1);

namespace Runalyze\View\Activity;

use Runalyze\Athlete;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationSettings;
use Runalyze\Bundle\CoreBundle\Component\Configuration\ActivityPlotSettings;
use Runalyze\Bundle\CoreBundle\Component\Configuration\RunalyzeConfigurationList;
use Runalyze\Bundle\CoreBundle\Component\Map\ActivityMapSettings;
use Runalyze\Configuration;
use Runalyze\Parameter\Application\ActivityRoutePrivacy;
use Runalyze\Parameter\Application\DistanceUnitSystem;
use Runalyze\Parameter\Application\ElevationMethod;
use Runalyze\Parameter\Application\EnergyUnit;
use Runalyze\Parameter\Application\HeartRateUnit;
use Runalyze\Parameter\Application\TemperatureUnit;
use Runalyze\Parameter\Application\WeekStart;
use SessionAccountHandler;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class LegacyActivityViewSettings implements ActivityPresentationSettings
{
    public function __construct(
        private TranslatorInterface $translator
    ) {}

    public function configuration(): ?RunalyzeConfigurationList
    {
        return null;
    }

    public function plotSettings(): ActivityPlotSettings
    {
        return Configuration::ActivityView($this->translator);
    }

    public function routePrivacy(): ActivityRoutePrivacy
    {
        return Configuration::Privacy($this->translator)->RoutePrivacy();
    }

    public function mapSettings(): ActivityMapSettings
    {
        $view = Configuration::ActivityView($this->translator);

        return new ActivityMapSettings(
            $view->mapLayer(),
            $view->mapZoomOnScroll(),
            $view->routePrecision(),
            $view->routeBreak(),
            $this->distanceUnitSystem()
        );
    }

    public function distanceDecimals(): int
    {
        return Configuration::ActivityView($this->translator)->decimals();
    }

    public function distanceUnitSystem(): DistanceUnitSystem
    {
        return Configuration::General($this->translator)->distanceUnitSystem();
    }

    public function energyUnit(): EnergyUnit
    {
        return Configuration::General($this->translator)->energyUnit();
    }

    public function heartRateUnit(): HeartRateUnit
    {
        return Configuration::General($this->translator)->heartRateUnit();
    }

    public function temperatureUnit(): TemperatureUnit
    {
        return Configuration::General($this->translator)->temperatureUnit();
    }

    public function weekStart(): WeekStart
    {
        return Configuration::General($this->translator)->weekStart();
    }

    public function runningSport(): int
    {
        return Configuration::General($this->translator)->runningSport();
    }

    public function athlete(): Athlete
    {
        $data = Configuration::Data($this->translator);

        return new Athlete(
            (int) SessionAccountHandler::getGender(),
            $data->HRmax(),
            $data->HRrest(),
            null,
            SessionAccountHandler::getBirthYear(),
            $data->vo2max()
        );
    }

    public function isAutomaticElevationCorrectionActivated(): bool
    {
        return Configuration::ActivityForm($this->translator)->correctElevation();
    }

    public function elevationCalculationMethod(): ElevationMethod
    {
        return Configuration::ActivityView($this->translator)->elevationMethod();
    }

    public function elevationCalculationThreshold(): int
    {
        return Configuration::ActivityView($this->translator)->elevationMinDiff();
    }

    public function additionalDistancePerPositiveElevation(): int
    {
        return Configuration::VO2max($this->translator)->correctionForPositiveElevation();
    }

    public function additionalDistancePerNegativeElevation(): int
    {
        return Configuration::VO2max($this->translator)->correctionForNegativeElevation();
    }

    public function useElevationCorrection(): bool
    {
        return Configuration::VO2max($this->translator)->useElevationCorrection();
    }

    public function vo2maxCorrectionFactor(): float
    {
        return Configuration::Data($this->translator)->vo2maxCorrectionFactor();
    }

    public function vo2maxIconCorrectionFactor(): float
    {
        return $this->vo2maxCorrectionFactor();
    }

    public function currentVO2maxShape(): float
    {
        return Configuration::Data($this->translator)->vo2max();
    }
}
