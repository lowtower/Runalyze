<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Configuration\Category;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\EnergyUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\HeartRateUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\TemperatureUnit;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\WeekStart;
use Runalyze\Configuration\Category\General as LegacyGeneral;

/**
 * @extends AbstractFormCategory<LegacyGeneral>
 */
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

    protected function getLegacyCategoryName(): string
    {
        return LegacyGeneral::class;
    }
}
