<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart;

use Runalyze\Metrics\Common\FormattableUnitInterface;
use Runalyze\Metrics\Common\UnitInterface;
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
}
