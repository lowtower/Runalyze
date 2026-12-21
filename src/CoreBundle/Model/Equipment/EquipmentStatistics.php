<?php

namespace Runalyze\Bundle\CoreBundle\Model\Equipment;

use Runalyze\Bundle\CoreBundle\Entity\Equipment;

class EquipmentStatistics
{
    /**
     * @var EquipmentStatistic[]
     */
    protected array $Equipments;

    /**
     * @param array<array{0: Equipment, num: int|numeric-string|null, max_pace: float|int|numeric-string|null, max_distance: float|int|numeric-string|null}> $queryResult
     */
    public function __construct(array $queryResult)
    {
        $activeEquipment = [];
        $inactiveEquipment = [];

        foreach ($queryResult as $row) {
            $equipmentStatistic = new EquipmentStatistic($row[0]);
            $equipmentStatistic->setNumberOfActivities($row['num'] === null ? null : (int) $row['num']);
            $equipmentStatistic->setMaximalPace($row['max_pace'] === null ? null : (float) $row['max_pace']);
            $equipmentStatistic->setMaximalDistance($row['max_distance'] === null ? null : (float) $row['max_distance']);

            if ($equipmentStatistic->getEquipment()->isActive()) {
                $activeEquipment[] = $equipmentStatistic;
            } else {
                $inactiveEquipment[] = $equipmentStatistic;
            }
        }

        $this->Equipments = array_merge($activeEquipment, $inactiveEquipment);
    }

    /**
     * @return EquipmentStatistic[]
     */
    public function getStatistics(): array
    {
        return $this->Equipments;
    }

    public function getCount(): int
    {
        return count($this->Equipments);
    }
}
