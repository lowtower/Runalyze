<?php

declare(strict_types=1);

namespace App\Services;

use App\Component\Configuration\UnitSystem;
use App\Component\Unit\DistanceUnit;
use App\Component\Unit\EnergyUnit;
use App\Component\Unit\PaceUnit;
use App\Component\Unit\TemperatureUnit;
use App\Component\Unit\WeightUnit;
use App\Entity\Account;
use App\Services\Configuration\ConfigurationManager;

class UnitSystemFactory
{
    public function getUnitSystem(ConfigurationManager $configurationManager, ?Account $account = null): UnitSystem
    {
        return $configurationManager->getList($account)
            ->getUnitSystem();
    }

    public function getDistanceUnit(ConfigurationManager $configurationManager, ?Account $account = null): DistanceUnit
    {
        return $this->getUnitSystem($configurationManager, $account)
            ->getDistanceUnit();
    }

    public function getElevationUnit(ConfigurationManager $configurationManager, ?Account $account = null): DistanceUnit
    {
        return $this->getUnitSystem($configurationManager, $account)
            ->getElevationUnit();
    }

    public function getStrideLengthUnit(ConfigurationManager $configurationManager, ?Account $account = null): DistanceUnit
    {
        return $this->getUnitSystem($configurationManager, $account)
            ->getStrideLengthUnit();
    }

    public function getEnergyUnit(ConfigurationManager $configurationManager, ?Account $account = null): EnergyUnit
    {
        return $this->getUnitSystem($configurationManager, $account)
            ->getEnergyUnit();
    }

    public function getTemperatureUnit(ConfigurationManager $configurationManager, ?Account $account = null): TemperatureUnit
    {
        return $this->getUnitSystem($configurationManager, $account)
            ->getTemperatureUnit();
    }

    public function getWindSpeedUnit(ConfigurationManager $configurationManager, ?Account $account = null): PaceUnit
    {
        return $this->getUnitSystem($configurationManager, $account)
            ->getWindSpeedUnit();
    }

    public function getWeightUnit(ConfigurationManager $configurationManager, ?Account $account = null): WeightUnit
    {
        return $this->getUnitSystem($configurationManager, $account)
            ->getWeightUnit();
    }
}
