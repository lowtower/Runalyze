<?php

declare(strict_types=1);

namespace Runalyze\Dataset\Keys;

abstract class AbstractEquipment extends AbstractKey
{
    public const string CONCAT_EQUIPMENT_KEY = 'concat_equipment';

    public function column(): string
    {
        return '';
    }

    public function requiresJoin(): bool
    {
        return true;
    }

    public function joinDefinition(string $tablePrefix): array
    {
        return [
            'column' => self::CONCAT_EQUIPMENT_KEY,
            'join' => 'LEFT JOIN `' . $tablePrefix . 'activity_equipment` AS `aeqp` ON `t`.`id` = `aeqp`.`activityid`',
            'field' => "GROUP_CONCAT(`aeqp`.`equipmentid` SEPARATOR ',') AS `" . self::CONCAT_EQUIPMENT_KEY . '`',
        ];
    }
}
