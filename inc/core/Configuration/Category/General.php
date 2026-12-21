<?php

/**
 * This file contains class::General
 * @package Runalyze\Configuration\Category
 */

namespace Runalyze\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\EnergyUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\HeartRateUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\TemperatureUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\WeekStart;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\WeightUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\SettingsFieldset;
use Runalyze\Bundle\CoreBundle\Services\ReloadFlag;
use Runalyze\Parameter\SelectRow;

/**
 * Configuration category: General
 * @author Hannes Christiansen
 * @package Runalyze\Configuration\Category
 */
class General extends \Runalyze\Configuration\Category
{
    /**
     * Internal key
     */
    protected function key(): string
    {
        return 'general';
    }

    protected function createHandles(): void
    {
        $this->createWeekStart();
        $this->createDistanceUnitSystem();
        $this->createWeightUnit();
        $this->createEnergyUnit();
        $this->createTemperatureUnit();
        $this->createHeartRateUnit();
        $this->createMainSport();
        $this->createRunningSport();
    }

    /**
     * Create: Beginning of the week
     */
    protected function createWeekStart(): void
    {
        $this->createHandle('WEEK_START', new WeekStart($this->translator));
    }

    public function weekStart(): \Runalyze\Parameter&WeekStart
    {
        /** @var WeekStart $parameter */
        $parameter = $this->object('WEEK_START');
        return $parameter;
    }

    /**
     * Create: DISTANCE_UNIT_SYSTEM
     */
    protected function createDistanceUnitSystem(): void
    {
        $this->createHandle('DISTANCE_UNIT_SYSTEM', new DistanceUnitSystem($this->translator));
    }

    /**
     * Unit system for distances
     */
    public function distanceUnitSystem(): \Runalyze\Parameter&DistanceUnitSystem
    {
        /** @var DistanceUnitSystem $parameter */
        $parameter = $this->object('DISTANCE_UNIT_SYSTEM');
        return $parameter;
    }

    /**
     * Create: WeightUnit
     */
    protected function createWeightUnit(): void
    {
        $this->createHandle('WEIGHT_UNIT', new WeightUnit($this->translator));
    }

    public function weightUnit(): \Runalyze\Parameter&WeightUnit
    {
        /** @var WeightUnit $parameter */
        $parameter = $this->object('WEIGHT_UNIT');
        return $parameter;
    }

    /**
     * Create: EnergyUnit
     */
    protected function createEnergyUnit(): void
    {
        $this->createHandle('ENERGY_UNIT', new EnergyUnit($this->translator));
    }

    public function energyUnit(): \Runalyze\Parameter&EnergyUnit
    {
        /** @var EnergyUnit $parameter */
        $parameter = $this->object('ENERGY_UNIT');
        return $parameter;
    }

    /**
     * Create: TemperatureUnit
     */
    protected function createTemperatureUnit(): void
    {
        $this->createHandle('TEMPERATURE_UNIT', new TemperatureUnit($this->translator));
    }

    public function temperatureUnit(): \Runalyze\Parameter&TemperatureUnit
    {
        /** @var TemperatureUnit $parameter */
        $parameter = $this->object('TEMPERATURE_UNIT');
        return $parameter;
    }

    /**
     * Create: HEART_RATE_UNIT
     */
    protected function createHeartRateUnit(): void
    {
        $this->createHandle('HEART_RATE_UNIT', new HeartRateUnit($this->translator));
    }

    public function heartRateUnit(): \Runalyze\Parameter&HeartRateUnit
    {
        /** @var HeartRateUnit $parameter */
        $parameter = $this->object('HEART_RATE_UNIT');
        return $parameter;
    }

    /**
     * Create: MAINSPORT
     */
    protected function createMainSport(): void
    {
        $this->createHandle('MAINSPORT', new SelectRow('1', [
            'table' => 'sport',
            'column' => 'name',
        ]));
    }

    public function mainSport(): int
    {
        return (int) $this->get('MAINSPORT');
    }

    /**
     * Create: RUNNINGSPORT
     */
    protected function createRunningSport(): void
    {
        $this->createHandle('RUNNINGSPORT', new SelectRow('1', [
            'table' => 'sport',
            'column' => 'name',
        ]));
    }

    public function runningSport(): int
    {
        return (int) $this->get('RUNNINGSPORT');
    }

    protected function registerReloadFlags(): void
    {
        $this->handle('DISTANCE_UNIT_SYSTEM')
            ->setReloadFlag(ReloadFlag::ALL);
        $this->handle('ENERGY_UNIT')
            ->setReloadFlag(ReloadFlag::ALL);
        $this->handle('WEIGHT_UNIT')
            ->setReloadFlag(ReloadFlag::PLUGINS);
        $this->handle('TEMPERATURE_UNIT')
            ->setReloadFlag(ReloadFlag::DATA_BROWSER);
        $this->handle('HEART_RATE_UNIT')
            ->setReloadFlag(ReloadFlag::DATA_BROWSER);
        $this->handle('WEEK_START')
            ->setReloadFlag(ReloadFlag::PAGE);
        $this->handle('MAINSPORT')
            ->setReloadFlag(ReloadFlag::PAGE);
    }

    /**
     * @param array<int, string> $sportOptions
     */
    public function createSettingsFieldset(array $sportOptions): SettingsFieldset
    {
        $fieldset = new SettingsFieldset($this->translator->trans('General settings'));

        $fieldset->addHandle($this->handle('WEEK_START'), [
            'label' => $this->translator->trans('Beginning of the week'),
        ]);

        $fieldset->addHandle($this->handle('DISTANCE_UNIT_SYSTEM'), [
            'label' => $this->translator->trans('Unit system for distances'),
            'tooltip' => $this->translator->trans('Changing the unit system for distances does not change pace units. You have to adjust them in sports configuration.'),
        ]);

        $fieldset->addHandle($this->handle('WEIGHT_UNIT'), [
            'label' => $this->translator->trans('Weight unit'),
        ]);

        $fieldset->addHandle($this->handle('ENERGY_UNIT'), [
            'label' => $this->translator->trans('Energy unit'),
        ]);

        $fieldset->addHandle($this->handle('TEMPERATURE_UNIT'), [
            'label' => $this->translator->trans('Temperature unit'),
        ]);

        $fieldset->addHandle($this->handle('HEART_RATE_UNIT'), [
            'label' => $this->translator->trans('Heart rate unit'),
        ]);

        $fieldset->addHandle($this->handle('MAINSPORT'), [
            'label' => $this->translator->trans('Main sport'),
        ], $sportOptions);

        return $fieldset;
    }
}
