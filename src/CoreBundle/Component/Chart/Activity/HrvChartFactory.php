<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity;

use Runalyze\Bundle\CoreBundle\Component\Activity\Data\HrvSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Tool\RrIntervals;
use Runalyze\Bundle\CoreBundle\Component\Chart\ChartDefinition;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class HrvChartFactory
{
    public function __construct(
        private TranslatorInterface $translator
    ) {}

    /**
     * @param array<int, int|float|string|null> $trackTimes elapsed seconds
     * @return array{ActivityChart, ActivityChart}
     */
    public function create(?int $activityId, HrvSeries $hrv, array $trackTimes = []): array
    {
        $raw = array_values($hrv->data());
        $filtered = new RrIntervals($raw)->intervals;
        $times = $this->timeAxis($raw, array_values($trackTimes));
        $points = [];

        if ($times === []) {
            foreach ($filtered as $index => $value) {
                $points[] = [$index, (float) $value];
            }
        } else {
            $index = 0;
            foreach ($raw as $offset => $value) {
                if (isset($filtered[$index]) && (float) $value === (float) $filtered[$index]) {
                    $points[] = [$times[$offset], (float) $filtered[$index]];
                    ++$index;
                }
            }
        }

        $differences = [];
        for ($i = 1, $count = count($points); $i < $count; ++$i) {
            $differences[] = [$points[$i][0], $points[$i][1] - $points[$i - 1][1]];
        }

        $xAxis = $times === [] ? [
            'show' => false,
        ] : [
            'formatter' => [
                'kind' => 'duration',
            ],
        ];

        return [
            $this->chart('hrv', $activityId, $this->translator->trans('R-R interval'), $xAxis, $points),
            $this->chart('hrv-sd', $activityId, $this->translator->trans('Difference'), $xAxis, $differences),
        ];
    }

    /**
     * @param list<int|float|string|null> $raw
     * @param list<int|float|string|null> $trackTimes
     * @return list<float>
     */
    private function timeAxis(array $raw, array $trackTimes): array
    {
        if ($trackTimes === [] || $raw === []) {
            return [];
        }

        foreach ($trackTimes as $time) {
            if (! is_numeric($time) || ! is_finite((float) $time) || (float) $time < 0.0) {
                return [];
            }
        }

        if (count($raw) === count($trackTimes)) {
            return array_map(static fn ($time): float => 1000.0 * (float) $time, $trackTimes);
        }

        $totalTime = 1000.0 * (float) array_last($trackTimes);
        $correctTime = abs(array_sum($raw) - $totalTime) > 0.005 * $totalTime;
        $elapsed = 0.0;
        $times = [];

        foreach ($raw as $interval) {
            $milliseconds = (float) $interval;
            $elapsed += $correctTime && $milliseconds < 1000.0 ? 1000.0 : $milliseconds;
            $times[] = $elapsed;
        }

        if ($correctTime && abs($elapsed - $totalTime) > 0.01 * $totalTime) {
            return [];
        }

        return $times;
    }

    /**
     * @param array<string, mixed> $xAxis
     * @param list<array{int|float, float}> $points
     */
    private function chart(string $key, ?int $activityId, string $label, array $xAxis, array $points): ActivityChart
    {
        $id = $key . '_' . $activityId;

        if ($points === []) {
            return new ActivityChart($key, $id, null);
        }

        return new ActivityChart($key, $id, new ChartDefinition($id, 600, 190, $xAxis, [[
            'minInterval' => 1,
            'formatter' => [
                'unit' => 'ms',
                'decimals' => 0,
            ],
        ]], [[
            'name' => $label,
            'type' => 'scatter',
            'color' => '#000000',
            'symbolSize' => 3,
            'data' => $points,
        ]], showLegend: false));
    }
}
