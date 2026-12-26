<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Data;

final class HrvSeries extends AbstractData implements LoopableSeries
{
    public const string ACTIVITYID = 'activityid';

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

    public function isArray(string $key): bool
    {
        return $key === self::DATA;
    }

    protected function canBeNull(string $key): bool
    {
        return $key === self::DATA;
    }

    protected function ignoreNonEmptyValue(string $key): bool
    {
        return $key === self::ACTIVITYID;
    }

    public function at(int $index, string $key): mixed
    {
        return $this->Data[$key][$index];
    }

    /**
     * @return array<int, float|int|numeric-string|null> unit: [ms]
     */
    public function data(): array
    {
        return $this->Data[self::DATA] ?? [];
    }
}
