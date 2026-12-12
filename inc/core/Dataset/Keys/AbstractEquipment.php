<?php

declare(strict_types=1);

/**
 * This file contains class::AbstractEquipment
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

/**
 * Abstract class for dataset keys that require equipment
 *
 * @author Hannes Christiansen
 * @package Runalyze\Dataset\Keys
 */
abstract class AbstractEquipment extends AbstractKey
{
    /**
     * @var string
     */
    public const CONCAT_EQUIPMENT_KEY = 'concat_equipment';

    /**
     * Database key
     * @return string
     */
    public function column()
    {
        return '';
    }

    /**
     * @return bool
     */
    public function requiresJoin()
    {
        return true;
    }

    /**
     * @return array array('column' => '...', 'join' => 'LEFT JOIN ...', 'field' => '`x`.`y`)
     */
    public function joinDefinition(?string $tablePrefix = null)
    {
        return [
            'column' => self::CONCAT_EQUIPMENT_KEY,
            'join' => 'LEFT JOIN `' . ($tablePrefix ?? PREFIX) . 'activity_equipment` AS `aeqp` ON `t`.`id` = `aeqp`.`activityid`',
            'field' => "GROUP_CONCAT(`aeqp`.`equipmentid` SEPARATOR ',') AS `" . self::CONCAT_EQUIPMENT_KEY . '`',
        ];
    }
}
