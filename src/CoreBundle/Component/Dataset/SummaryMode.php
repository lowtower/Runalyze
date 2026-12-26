<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset;

enum SummaryMode
{
    /**
     * Weighted by the duration, activities with the value zero are ignored.
     */
    case Average;

    /**
     * Weighted by the duration, activities with the value zero count.
     */
    case AverageWithZero;

    case Sum;

    case Maximum;

    /**
     * Weighted by the duration, only activities with `use_vo2max` count.
     */
    case VO2max;

    /**
     * @return string SQL expression with the field name as alias
     */
    public function query(string $field, bool $elevationCorrection = false): string
    {
        $expression = match ($this) {
            self::Average => '1.0*SUM(`s`*`' . $field . '`*(`' . $field . '` != 0))/NULLIF(SUM(`s`*(`' . $field . '` != 0)),0)',
            self::AverageWithZero => '1.0*SUM(`s`*`' . $field . '`)/NULLIF(SUM(`s`),0)',
            self::Sum => 'SUM(`' . $field . '`)',
            self::Maximum => 'MAX(`' . $field . '`)',
            self::VO2max => self::vo2maxAverage($elevationCorrection),
        };

        return $expression . ' as `' . $field . '`';
    }

    private static function vo2maxAverage(bool $elevationCorrection): string
    {
        $value = $elevationCorrection ? 'CASE WHEN `vo2max_with_elevation`>0 THEN `vo2max_with_elevation` ELSE `vo2max` END' : '`vo2max`';

        return '1.0*SUM(CASE WHEN `use_vo2max`=1 AND `vo2max`>0 THEN (' . $value . ')*`s` ELSE 0 END)'
            . '/NULLIF(SUM(CASE WHEN `use_vo2max`=1 AND `vo2max`>0 THEN `s` ELSE 0 END),0)';
    }
}
