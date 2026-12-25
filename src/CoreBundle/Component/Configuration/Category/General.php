<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\EnergyUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\HeartRateUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\Select;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\TemperatureUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\WeekStart;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\WeightUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\SettingsField;
use Runalyze\Bundle\CoreBundle\Component\Configuration\SettingsFieldset;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;

class General extends AbstractFormCategory
{
    /**
     * @return array<string, string>
     */
    public function getDefaultVariables(): array
    {
        return [
            'WEEK_START' => '1',
            'DISTANCE_UNIT_SYSTEM' => 'metric',
            'WEIGHT_UNIT' => 'kg',
            'ENERGY_UNIT' => 'kcal',
            'TEMPERATURE_UNIT' => '°C',
            'HEART_RATE_UNIT' => 'hfmax',
            'MAINSPORT' => '1',
            'RUNNINGSPORT' => '1',
        ];
    }

    public function getWeekStart(): WeekStart
    {
        $weekStart = new WeekStart($this->translator);
        $weekStart->set($this->Variables['WEEK_START']);

        return $weekStart;
    }

    public function getDistanceUnitSystem(): DistanceUnitSystem
    {
        $unitSystem = new DistanceUnitSystem($this->translator);
        $unitSystem->set($this->Variables['DISTANCE_UNIT_SYSTEM']);

        return $unitSystem;
    }

    public function getTemperatureUnit(): TemperatureUnit
    {
        $unit = new TemperatureUnit($this->translator);
        $unit->set($this->Variables['TEMPERATURE_UNIT']);

        return $unit;
    }

    public function getEnergyUnit(): EnergyUnit
    {
        $unit = new EnergyUnit($this->translator);
        $unit->set($this->Variables['ENERGY_UNIT']);

        return $unit;
    }

    public function getHeartRateUnit(): HeartRateUnit
    {
        $unit = new HeartRateUnit($this->translator);
        $unit->set($this->Variables['HEART_RATE_UNIT']);

        return $unit;
    }

    public function getRunningSport(): int
    {
        return (int) $this->Variables['RUNNINGSPORT'];
    }

    public function getMainSport(): int
    {
        return (int) $this->Variables['MAINSPORT'];
    }

    /**
     * @param array<int, string> $sportOptions
     */
    public function createSettingsFieldset(array $sportOptions): SettingsFieldset
    {
        $weightUnit = new WeightUnit($this->translator);
        $weightUnit->set($this->Variables['WEIGHT_UNIT']);

        $mainSport = new Select((string) $this->Variables['MAINSPORT'], $sportOptions);

        return new SettingsFieldset(
            'general',
            $this->translator->trans('General settings'),
            [
                new SettingsField(
                    'WEEK_START',
                    $this->getWeekStart(),
                    $this->translator->trans('Beginning of the week'),
                    reloadFlag: ReloadFlag::PAGE
                ),
                new SettingsField(
                    'DISTANCE_UNIT_SYSTEM',
                    $this->getDistanceUnitSystem(),
                    $this->translator->trans('Unit system for distances'),
                    $this->translator->trans('Changing the unit system for distances does not change pace units. You have to adjust them in sports configuration.'),
                    ReloadFlag::ALL
                ),
                new SettingsField(
                    'WEIGHT_UNIT',
                    $weightUnit,
                    $this->translator->trans('Weight unit'),
                    reloadFlag: ReloadFlag::PLUGINS
                ),
                new SettingsField(
                    'ENERGY_UNIT',
                    $this->getEnergyUnit(),
                    $this->translator->trans('Energy unit'),
                    reloadFlag: ReloadFlag::ALL
                ),
                new SettingsField(
                    'TEMPERATURE_UNIT',
                    $this->getTemperatureUnit(),
                    $this->translator->trans('Temperature unit'),
                    reloadFlag: ReloadFlag::DATA_BROWSER
                ),
                new SettingsField(
                    'HEART_RATE_UNIT',
                    $this->getHeartRateUnit(),
                    $this->translator->trans('Heart rate unit'),
                    reloadFlag: ReloadFlag::DATA_BROWSER
                ),
                new SettingsField(
                    'MAINSPORT',
                    $mainSport,
                    $this->translator->trans('Main sport'),
                    reloadFlag: ReloadFlag::PAGE
                ),
            ]
        );
    }
}
