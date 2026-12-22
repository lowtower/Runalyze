<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use Runalyze\Bundle\CoreBundle\Entity\Account;
use Runalyze\Bundle\CoreBundle\Entity\Equipment;
use Runalyze\Bundle\CoreBundle\Entity\EquipmentType;
use Runalyze\Bundle\CoreBundle\Entity\Training;

final class ActivityEquipmentMap
{
    /**
     * @var array<int, list<Equipment>>
     */
    private array $sportEquipment = [];

    public function __construct(Account $account, ActivityImportReport $report)
    {
        $report->log('Use account equipments for automatic-equipment-mapping of ' . $account->getUsername() . ':');
        foreach ($account->getEquipment() as $equipment) {
            if ($equipment->getType()->getInput() != EquipmentType::CHOICE_SINGLE) {
                continue;
            }

            foreach ($equipment->getSport() as $sport) {
                $id = $sport->requireId();
                $this->sportEquipment[$id][] = $equipment;
                $report->log('- ' . $equipment->getType()->getName() . ':' . $equipment->getName() . ' -> sport=' . $id . '/' . $sport->getName());
            }
        }
    }

    public function apply(Training $activity, ActivityImportReport $report): void
    {
        $date = $activity->getDateTime();
        $sportId = $activity->getSport()
            ->requireId();
        $byType = [];

        foreach ($this->sportEquipment[$sportId] ?? [] as $equipment) {
            $start = $equipment->getDateStart();
            $end = $equipment->getDateEnd()?->setTime(23, 59, 59);

            if (($start === null || $start < $date) && ($end === null || $date <= $end)) {
                $byType[$equipment->getType()->requireId()][$equipment->requireId()] = $equipment;
            }
        }

        foreach ($byType as $matches) {
            foreach ($matches as $equipment) {
                if (count($matches) === 1) {
                    $activity->addEquipment($equipment);
                } else {
                    $report->log('<fg=yellow>more than one active equipment found for activity-date=' . $date->format('Y-m-d H:i')
                        . ': category=' . $equipment->getType()->getName() . ' and equipment=' . $equipment->getId() . '/' . $equipment->getName()
                        . '; mapping canceled for this category!</>');
                }
            }
        }
    }
}
