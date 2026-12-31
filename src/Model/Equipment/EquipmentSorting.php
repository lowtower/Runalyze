<?php

declare(strict_types=1);

namespace App\Model\Equipment;

use App\Component\Unit\PaceUnit;

enum EquipmentSorting: string
{
    case DefaultOrder = 'default';
    case Name = 'name';
    case Activities = 'activities';
    case Since = 'since';
    case AverageDistance = 'averageDistance';
    case AveragePace = 'averagePace';
    case MaximalDistance = 'maximalDistance';
    case MaximalPace = 'maximalPace';
    case Time = 'time';
    case Distance = 'distance';
    case Notes = 'notes';

    /**
     * @param list<EquipmentStatistic> $statistics
     * @return list<EquipmentStatistic>
     */
    public function sort(array $statistics, bool $ascending, PaceUnit $paceUnit): array
    {
        usort($statistics, function (EquipmentStatistic $a, EquipmentStatistic $b) use ($ascending, $paceUnit): int {
            $left = $this->valueOf($a, $paceUnit);
            $right = $this->valueOf($b, $paceUnit);
            if ($left === null || $right === null) {
                return ($left === null) <=> ($right === null);
            }

            $comparison = is_string($left) && is_string($right)
                ? strnatcasecmp($left, $right)
                : $left <=> $right;

            return $ascending ? $comparison : -$comparison;
        });

        return $statistics;
    }

    private function valueOf(EquipmentStatistic $statistic, PaceUnit $paceUnit): int|float|string|null
    {
        $equipment = $statistic->getEquipment();
        $distance = $equipment->getDistance();
        $activities = $statistic->getNumberOfActivities();
        $pace = $equipment->getPace();
        $maximalPace = $statistic->getMaximalPace();
        $maximalDistance = $statistic->getMaximalDistance();

        return match ($this) {
            self::DefaultOrder => null,
            self::Name => $equipment->getName(),
            self::Activities => $activities,
            self::Since => $equipment->getDateStart()?->getTimestamp(),
            self::AverageDistance => $activities > 0 ? $distance / $activities : null,
            self::AveragePace => $pace !== null ? $paceUnit->fromBaseUnit($pace) : null,
            self::MaximalDistance => $maximalDistance > 0 ? $maximalDistance : null,
            self::MaximalPace => $maximalPace > 0 ? $paceUnit->fromBaseUnit($maximalPace) : null,
            self::Time => $equipment->getTime() > 0 ? $equipment->getTime() : null,
            self::Distance => $equipment->getTotalDistance() > 0 ? $equipment->getTotalDistance() : null,
            self::Notes => $equipment->getNotes(),
        };
    }
}
