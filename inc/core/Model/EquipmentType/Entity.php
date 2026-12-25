<?php

declare(strict_types=1);

/**
 * This file contains class::Entity
 * @package Runalyze\Model\EquipmentType
 */

namespace Runalyze\Model\EquipmentType;

use Runalyze\Model;

/**
 * Type entity
 *
 * @author Hannes Christiansen
 * @package Runalyze\Model\EquipmentType
 */
class Entity extends Model\EntityWithID
{
    /**
     * Key: name
     */
    public const string NAME = 'name';

    /**
     * Key: input
     */
    public const string INPUT = 'input';

    /**
     * Key: max distance
     */
    public const string MAX_KM = 'max_km';

    /**
     * Key: max duration
     */
    public const string MAX_TIME = 'max_time';

    /**
     * All properties
     * @return array<int, string>
     */
    public static function allDatabaseProperties(): array
    {
        return [
            self::NAME,
            self::INPUT,
            self::MAX_KM,
            self::MAX_TIME,
        ];
    }

    /**
     * @return array<int, string>
     */
    public function properties(): array
    {
        return self::allDatabaseProperties();
    }

    public function name(): string
    {
        return $this->Data[self::NAME];
    }
}
