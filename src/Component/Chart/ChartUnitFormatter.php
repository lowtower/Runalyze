<?php

declare(strict_types=1);

namespace App\Component\Chart;

use App\Component\Unit\DistanceUnit;
use App\Component\Unit\FormattableUnitInterface;
use App\Component\Unit\PaceUnit;
use App\Component\Unit\UnitInterface;
use InvalidArgumentException;

final class ChartUnitFormatter
{
    /**
     * @return array{kind: string, unit: string, decimals?: int}
     */
    public static function forConvertedValue(UnitInterface $unit): array
    {
        if ($unit instanceof PaceUnit && $unit->isTimeFormat()) {
            return [
                'kind' => 'pace-seconds',
                'unit' => $unit->getAppendix(),
            ];
        }

        $decimals = $unit instanceof FormattableUnitInterface ? $unit->getDecimals() : null;

        return [
            'kind' => 'number',
            'unit' => $unit->getAppendix(),
            ...($decimals === null ? [] : [
                'decimals' => $decimals,
            ]),
        ];
    }

    /**
     * @return array{kind: string, unit: string, decimals?: int, conversion: 'factor'|'dividend', multiplier: float}
     * @throws InvalidArgumentException
     */
    public static function forBaseValue(UnitInterface $unit): array
    {
        if (! $unit instanceof DistanceUnit && ! $unit instanceof PaceUnit) {
            throw new InvalidArgumentException('Unsupported chart base unit: ' . $unit::class);
        }

        return [
            ...self::forConvertedValue($unit),
            'conversion' => $unit instanceof PaceUnit && ! $unit->isTimeFormat() ? 'dividend' : 'factor',
            'multiplier' => $unit->fromBaseUnit(1.0),
        ];
    }
}
