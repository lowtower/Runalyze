<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use Runalyze\Athlete;
use Runalyze\Parameter\Application\DistanceUnitSystem;
use Runalyze\Parameter\Application\EnergyUnit;
use Runalyze\Parameter\Application\HeartRateUnit;
use Runalyze\Parameter\Application\TemperatureUnit;

interface ActivityViewSettings
{
    public function distanceDecimals(): int;

    public function distanceUnitSystem(): DistanceUnitSystem;

    public function energyUnit(): EnergyUnit;

    public function heartRateUnit(): HeartRateUnit;

    public function temperatureUnit(): TemperatureUnit;

    public function runningSport(): int;

    public function athlete(): Athlete;

    public function useElevationCorrection(): bool;

    public function vo2maxCorrectionFactor(): ?float;

    public function vo2maxIconCorrectionFactor(): float;

    public function currentVO2maxShape(): float;
}
