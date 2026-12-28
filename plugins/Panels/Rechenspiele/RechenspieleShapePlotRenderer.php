<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Panels\Rechenspiele;

use App\Component\Chart\ChartColor;
use App\Component\Chart\ChartDefinition;
use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class RechenspieleShapePlotRenderer
{
    public function __construct(
        private TranslatorInterface $translator
    ) {}

    /**
     * @param array<int, float> $atl
     * @param array<int, float> $ctl
     * @param array<int, float> $tsb
     * @param array<int, float> $trimp
     * @param array<int, float> $vo2max
     * @param array<int, float> $dailyVo2max
     * @param array<int, int> $marathonShape
     * @return array{plot_id: string, chart: array{id: string, width: int, height: int, specification: string}|null}
     *
     * @throws JsonException if chart serialization fails
     */
    public function render(
        string $range,
        string $model,
        array $atl,
        array $ctl,
        array $tsb,
        array $trimp,
        array $vo2max,
        array $dailyVo2max,
        array $marathonShape,
        bool $showInPercent,
        float $maxTrimp,
        bool $hasData,
        DateTimeZone $timezone,
        ?int $limitedYear = null,
        ?int $futureStartTimestamp = null,
        ?int $futureEndTimestamp = null
    ): array {
        $plotId = 'form' . $range . $model;

        if (! $hasData) {
            return [
                'plot_id' => $plotId,
                'chart' => null,
            ];
        }

        $series = [[
            'name' => $this->translator->trans('Fitness (CTL)'),
            'color' => ChartColor::Blue,
            'data' => $this->points($ctl),
            'fillOpacity' => 0.3,
        ]];

        if ($model === 'banister') {
            $series[] = [
                'name' => 'TSB',
                'color' => ChartColor::Aqua,
                'data' => $this->points($tsb),
                'fillOpacity' => 0.2,
            ];
        }

        $series[] = [
            'name' => $this->translator->trans('Fatigue (ATL)'),
            'color' => ChartColor::Orange,
            'data' => $this->points($atl),
            'fillOpacity' => $model === 'banister' ? 0.2 : 0.3,
        ];
        $series[] = [
            'name' => $this->translator->trans('avg.') . ' VO2max',
            'color' => ChartColor::Text,
            'data' => $this->points($vo2max),
            'axis' => 1,
        ];
        $series[] = [
            'name' => 'TRIMP',
            'type' => 'bar',
            'color' => ChartColor::Outline,
            'data' => $this->points($trimp),
            'axis' => 2,
            'barWidth' => 2,
            'z' => 4,
        ];
        $series[] = [
            'name' => 'VO2max',
            'type' => 'scatter',
            'color' => ChartColor::Muted,
            'data' => $this->points($dailyVo2max),
            'axis' => 1,
            'symbolSize' => 4,
            'z' => 5,
        ];
        $series[] = [
            'name' => $this->translator->trans('Marathon shape'),
            'color' => ChartColor::Purple,
            'data' => $this->points($marathonShape),
            'axis' => 3,
        ];

        $xAxis = [
            'type' => 'time',
            'axisLine' => true,
            'splitLine' => true,
            'minInterval' => 28 * 86400000,
            'formatter' => [
                'kind' => $range === 'lasthalf' || $limitedYear !== null ? 'month-short' : 'month-year',
                'timeZone' => 'UTC',
            ],
        ];

        if ($limitedYear !== null) {
            $xAxis['min'] = new DateTimeImmutable($limitedYear . '-01-01 01:00:00', $timezone)->getTimestamp() * 1000;
            $xAxis['max'] = new DateTimeImmutable($limitedYear . '-12-31 01:00:00', $timezone)->getTimestamp() * 1000;
        }

        $primaryAxis = [
            'position' => 'left',
            'minInterval' => 1,
            'axisLine' => true,
            'splitLine' => true,
        ];
        if ($showInPercent) {
            $primaryAxis['min'] = 0;
            $primaryAxis['max'] = 100;
            $primaryAxis['formatter'] = [
                'unit' => '%',
            ];
        }

        $maxShape = $marathonShape === [] ? 100 : ceil(max($marathonShape) / 100) * 100;

        if ($futureStartTimestamp !== null && $futureEndTimestamp !== null) {
            $series[0]['markings'] = [[
                'axis' => 'x',
                'from' => $futureStartTimestamp * 1000,
                'to' => $futureEndTimestamp * 1000,
                'color' => 'rgba(255,255,255,0.3)',
            ]];
        }

        return [
            'plot_id' => $plotId,
            'chart' => new ChartDefinition($plotId, 800, 450, $xAxis, [
                $primaryAxis,
                [
                    'position' => 'right',
                    'minInterval' => 1,
                    'axisLine' => true,
                    'splitLine' => false,
                ],
                [
                    'position' => 'right',
                    'offset' => 44,
                    'axisLine' => true,
                    'splitLine' => false,
                    'min' => 0,
                    'max' => $maxTrimp * 2,
                ],
                [
                    'position' => 'right',
                    'offset' => 88,
                    'axisLine' => true,
                    'splitLine' => false,
                    'min' => 0,
                    'max' => $maxShape,
                    'formatter' => [
                        'unit' => '%',
                    ],
                ],
            ], $series)->templateData(),
        ];
    }

    /**
     * @param array<int, int|float> $values
     * @return list<array{int, int|float}>
     */
    private function points(array $values): array
    {
        ksort($values, SORT_NUMERIC);
        $points = [];
        foreach ($values as $timestamp => $value) {
            $points[] = [$timestamp, $value];
        }

        return $points;
    }
}
