<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Unit\DistanceUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\FormattableUnitInterface;
use Runalyze\Bundle\CoreBundle\Component\Unit\PaceUnit;
use Runalyze\Bundle\CoreBundle\Component\Unit\UnitInterface;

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
