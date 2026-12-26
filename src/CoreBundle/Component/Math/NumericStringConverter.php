<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Math;

final class NumericStringConverter
{
    public static function toNumber(string $value): float|int|null
    {
        return is_numeric($value) ? $value + 0 : null;
    }

    /**
     * @param array<int, string> $values
     * @return array<int, float|int|null>
     */
    public static function toNumbers(array $values): array
    {
        return array_map(self::toNumber(...), $values);
    }
}
