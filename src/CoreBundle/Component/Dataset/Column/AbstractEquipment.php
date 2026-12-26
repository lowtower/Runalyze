<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;

abstract class AbstractEquipment extends AbstractDatasetColumn
{
    public const string CONCAT_EQUIPMENT_KEY = 'concat_equipment';

    public function joinDefinition(string $tablePrefix): array
    {
        return [
            'alias' => self::CONCAT_EQUIPMENT_KEY,
            'join' => 'LEFT JOIN `' . $tablePrefix . 'activity_equipment` AS `aeqp` ON `t`.`id` = `aeqp`.`activityid`',
            'field' => "GROUP_CONCAT(`aeqp`.`equipmentid` SEPARATOR ',') AS `" . self::CONCAT_EQUIPMENT_KEY . '`',
        ];
    }
}
