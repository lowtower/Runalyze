<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services;

use Runalyze\Bundle\CoreBundle\Component\Configuration\UnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Unit\DistanceUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\EnergyUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\TemperatureUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\WeightUnit;
use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Services\Configuration\ConfigurationManager;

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
