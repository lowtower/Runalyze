<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart;

use InvalidArgumentException;
use Runalyze\Metrics\Common\FormattableUnitInterface;
use Runalyze\Metrics\Common\UnitInterface;
use Runalyze\Metrics\Distance\Unit\AbstractDistanceUnit;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceInDecimalFormatUnit;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceInTimeFormatUnit;

final class ChartUnitFormatter
{
    /**
     * @return array{kind: string, unit: string, decimals?: int}
     */
    public static function forConvertedValue(UnitInterface $unit): array
    {
        if ($unit instanceof AbstractPaceInTimeFormatUnit) {
            return [
                'kind' => 'pace-seconds',
                'unit' => $unit->getAppendix(),
            ];
        }

        return [
            'kind' => 'number',
            'unit' => $unit->getAppendix(),
            ...($unit instanceof FormattableUnitInterface ? [
                'decimals' => $unit->getDecimals(),
            ] : []),
        ];
    }

    /**
     * @return array{kind: string, unit: string, decimals?: int, conversion: 'factor'|'dividend', multiplier: float}
     * @throws InvalidArgumentException
     */
    public static function forBaseValue(UnitInterface $unit): array
    {
        if ($unit instanceof AbstractPaceInDecimalFormatUnit) {
            return [
                ...self::forConvertedValue($unit),
                'conversion' => 'dividend',
                'multiplier' => (float) $unit->getDividendFromBaseUnit(),
            ];
        }

        if ($unit instanceof AbstractDistanceUnit || $unit instanceof AbstractPaceInTimeFormatUnit) {
            return [
                ...self::forConvertedValue($unit),
                'conversion' => 'factor',
                'multiplier' => (float) $unit->fromBaseUnit(1.0),
            ];
        }

        throw new InvalidArgumentException('Unsupported chart base unit: ' . $unit::class);
    }
}
