<?php

declare(strict_types=1);

namespace App\Component\Activity;

use App\Component\Account\Athlete;
use App\Component\Configuration\Parameter\DistanceUnitSystem;
use App\Component\Configuration\Parameter\ElevationMethod;
use App\Component\Configuration\Parameter\EnergyUnit;
use App\Component\Configuration\Parameter\HeartRateUnit;
use App\Component\Configuration\Parameter\TemperatureUnit;
use App\Component\Configuration\Parameter\WeekStart;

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

    public function vo2maxCorrectionFactor(): float;

    public function vo2maxIconCorrectionFactor(): float;

    public function currentVO2maxShape(): float;
}
