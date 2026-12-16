<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use Runalyze\Athlete;
use Runalyze\Parameter\Application\DistanceUnitSystem;
use Runalyze\Parameter\Application\ElevationMethod;
use Runalyze\Parameter\Application\EnergyUnit;
use Runalyze\Parameter\Application\HeartRateUnit;
use Runalyze\Parameter\Application\TemperatureUnit;
use Runalyze\Parameter\Application\WeekStart;

interface ActivityViewSettings
{
    public function distanceDecimals(): int;

    public function distanceUnitSystem(): DistanceUnitSystem;

    public function energyUnit(): EnergyUnit;

    public function heartRateUnit(): HeartRateUnit;

    public function temperatureUnit(): TemperatureUnit;

    public function weekStart(): WeekStart;

    public function runningSport(): int;

    public function athlete(): Athlete;

    public function elevationCalculationMethod(): ElevationMethod;

    public function elevationCalculationThreshold(): int;

    public function useElevationCorrection(): bool;

    public function additionalDistancePerPositiveElevation(): int;

    public function additionalDistancePerNegativeElevation(): int;

    public function vo2maxCorrectionFactor(): ?float;

    public function vo2maxIconCorrectionFactor(): float;

    public function currentVO2maxShape(): float;
}
