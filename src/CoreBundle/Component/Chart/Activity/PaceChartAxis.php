<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity;

use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\PaceAxisType;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceInTimeFormatUnit;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceUnit;
use Runalyze\Metrics\Velocity\Unit\SecondsPer100m;
use Runalyze\Metrics\Velocity\Unit\SecondsPer100y;
use Runalyze\Metrics\Velocity\Unit\SecondsPer500m;
use Runalyze\Metrics\Velocity\Unit\SecondsPer500y;
use Runalyze\Metrics\Velocity\Unit\SecondsPerMile;

final readonly class PaceChartAxis
{
    /**
     * @param non-empty-list<float> $values
     * @return array<string, mixed>
     */
    public function create(
        AbstractPaceUnit $unit,
        array $values,
        string $mode,
        bool $ignoreOutliers,
        ?int $minimumSeconds = null,
        ?int $maximumSeconds = null
    ): array {
        if (! $unit instanceof AbstractPaceInTimeFormatUnit) {
            return [
                'formatter' => [
                    'unit' => $unit->getAppendix(),
                    'decimals' => 1,
                ],
            ];
        }

        $axis = [
            'formatter' => [
                'kind' => 'duration',
            ],
        ];
        sort($values, SORT_NUMERIC);
        $min = min($values);
        $max = max($values);
        $limited = false;

        if ($ignoreOutliers && $max - $min > 120000) {
            $count = count($values);
            $min = 10000 * floor($values[(int) round(0.05 * $count)] / 10000);
            $max = 10000 * ceil($values[max(0, (int) round(0.95 * $count) - 1)] / 10000);
            $limited = true;
        }

        if ($max > 3000000) {
            $max = 3000000;
            $limited = true;
        }

        $manualMin = $minimumSeconds !== null && $minimumSeconds > 0 ? 1000 * $minimumSeconds : null;
        $manualMax = $maximumSeconds !== null && $maximumSeconds > 0 ? 1000 * $maximumSeconds : null;

        if ($mode === PaceAxisType::AS_SPEED) {
            return [
                ...$axis,
                ...$this->reciprocalBounds($unit, $min, $max, $manualMin, $manualMax),
                'transform' => 'reciprocal',
            ];
        }

        if ($mode === PaceAxisType::REVERSE) {
            $axis['inverse'] = true;
        }

        if ($manualMin !== null || $manualMax !== null) {
            $min = $manualMin !== null && $min < $manualMin ? $manualMin : 60000 * floor($min / 60000);
            $max = $manualMax !== null && $max > $manualMax ? $manualMax : 60000 * floor($max / 60000);
            $limited = true;
        }

        if ($limited) {
            $axis['min'] = max(0, $min);
            $axis['max'] = max($axis['min'] + 10000, $max);
        }

        return $axis;
    }

    /**
     * @return array{min: int|float, max: int|float, ticks: list<int|float>}
     */
    private function reciprocalBounds(
        AbstractPaceInTimeFormatUnit $unit,
        float $dataMin,
        float $dataMax,
        ?int $manualMin,
        ?int $manualMax
    ): array {
        $seconds = match (true) {
            $unit instanceof SecondsPerMile => [240, 300, 360, 450, 600, 900, 3600],
            $unit instanceof SecondsPer100m, $unit instanceof SecondsPer100y => [10, 60, 120, 180, 240, 720],
            $unit instanceof SecondsPer500m, $unit instanceof SecondsPer500y => [60, 120, 180, 240, 720],
            default => [120, 180, 240, 300, 360, 480, 600, 3600],
        };
        $ticks = array_map(static fn (int $value): int => 1000 * $value, $seconds);
        $min = min($ticks);
        $max = max($ticks);
        foreach ($ticks as $tick) {
            if ($tick <= $dataMin) {
                $min = $tick;
            }
        }

        foreach ($ticks as $tick) {
            if ($tick >= $dataMax) {
                $max = $tick;
                break;
            }
        }

        $min = $manualMin ?? ($dataMin < $min ? $dataMin : $min);
        $dataMax = min($dataMax, 3000000);
        $max = $manualMax ?? ($dataMax > $max ? $dataMax : $max);
        $min = max(1000, $min);
        $max = max($min + 10000, $max);
        $visibleTicks = array_values(array_filter($ticks, static fn (int $tick): bool => $tick >= $min && $tick <= $max));

        if (! in_array($min, $visibleTicks, true)) {
            array_unshift($visibleTicks, $min);
        }

        if (! in_array($max, $visibleTicks, true)) {
            $visibleTicks[] = $max;
        }

        return [
            'min' => $min,
            'max' => $max,
            'ticks' => array_values(array_unique($visibleTicks, SORT_NUMERIC)),
        ];
    }
}
