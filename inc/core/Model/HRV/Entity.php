<?php

declare(strict_types=1);

/**
 * This file contains class::Entity
 * @package Runalyze\Model\HRV
 */

namespace Runalyze\Model\HRV;

use Runalyze\Model;
use Runalyze\Model\StoredSeries;

/**
 * HRV entity
 *
 * @author Hannes Christiansen
 * @package Runalyze\Model\HRV
 */
class Entity extends Model\EntityWithID implements Model\Loopable
{
    /**
     * Key: acitivityid
     */
    public const string ACTIVITYID = 'activityid';

    /**
     * Key: data
     */
    public const string DATA = 'data';

    /**
     * @param array<string, mixed> $row stored values, which may be incomplete or invalid
     */
    public static function fromDatabase(array $row): self
    {
        return new self(StoredSeries::withPositiveValuesOnly($row, self::DATA));
    }

    /**
     * @return array<int, string>
     */
    public static function allProperties(): array
    {
        return [
            self::ACTIVITYID,
            self::DATA,
        ];
    }

    /**
     * @return array<int, string>
     */
    public function properties(): array
    {
        return self::allProperties();
    }

    /**
     * Is the property an array?
     * @param string $key
     */
    public function isArray($key): bool
    {
        return $key == self::DATA;
    }

    /**
     * Can be null?
     * @param string $key
     */
    protected function canBeNull($key): bool
    {
        return $key === self::DATA;
    }

    /**
     * Ignore a key while checking for emptiness
     * @param string $key enum
     */
    protected function ignoreNonEmptyValue($key): bool
    {
        return $key == self::ACTIVITYID;
    }

    /**
     * Value at
     *
     * Remark: This method may throw index offsets.
     */
    public function at(int $index, string $key): mixed
    {
        return $this->Data[$key][$index];
    }

    /**
     * Get activitiy id
     * @return int
     */
    public function activityID()
    {
        return $this->Data[self::ACTIVITYID];
    }

    /**
     * @return array<int, float|int|numeric-string|null> unit: [ms]
     */
    public function data()
    {
        return $this->Data[self::DATA];
    }
}
