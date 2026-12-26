<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollector;
use Runalyze\Bundle\CoreBundle\Component\Chart\ChartDefinition;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class SensorChartFactory
{
    private TrackChartData $trackData;

    public function __construct(
        private TranslatorInterface $translator,
        ?TrackChartData $trackData = null
    ) {
        $this->trackData = $trackData ?? new TrackChartData($translator);
    }

    /**
     * @throws InvalidArgumentException
     */
    public function createRunScribe(ActivityPresentationContext $context, string $key, DistanceUnitSystem $distanceUnit, bool $smooth): ActivityChart
    {
        [$label, $left, $right, $leftColor, $rightColor, $unit, $decimals, $interval] = match ($key) {
            'impact_gs' => [
                $this->translator->trans('Impact Gs'),
                TrackSeries::IMPACT_GS_LEFT,
                TrackSeries::IMPACT_GS_RIGHT,
                'rgb(98,182,0)',
                'rgb(47,131,0)',
                'G',
                1,
                0.2,
            ],
            'braking_gs' => [
                $this->translator->trans('Braking Gs'),
                TrackSeries::BRAKING_GS_LEFT,
                TrackSeries::BRAKING_GS_RIGHT,
                'rgb(241,64,41)',
                'rgb(190,13,0)',
                'G',
                1,
                0.2,
            ],
            'footstrike_type' => [
                $this->translator->trans('Footstrike'),
                TrackSeries::FOOTSTRIKE_TYPE_LEFT,
                TrackSeries::FOOTSTRIKE_TYPE_RIGHT,
                'rgb(124,181,236)',
                'rgb(73,130,185)',
                '',
                0,
                1,
            ],
            'pronation_excursion' => [
                $this->translator->trans('Pronation excursion'),
                TrackSeries::PRONATION_EXCURSION_LEFT,
                TrackSeries::PRONATION_EXCURSION_RIGHT,
                'rgb(234,46,195)',
                'rgb(183,0,144)',
                '°',
                1,
                1,
            ],
            default => throw new InvalidArgumentException('Unknown RunScribe metric: ' . $key),
        };
        $axis = [
            'minInterval' => $interval,
            'formatter' => [
                'unit' => $unit,
                'decimals' => $decimals,
            ],
        ];
        $markings = [];

        if ($key === 'footstrike_type') {
            $axis['min'] = 0;
            $axis['max'] = 16.5;
            $axis['ticks'] = [6, 12];
            $markings = [
                [
                    'axis' => 'y',
                    'from' => 6,
                    'to' => 12,
                    'color' => 'rgba(124,181,236,0.05)',
                ],
                [
                    'axis' => 'y',
                    'from' => 12,
                    'to' => 16.5,
                    'color' => 'rgba(124,181,236,0.15)',
                ],
            ];
        }

        return $this->create($context, $key, $distanceUnit, $smooth, [[
            'axis' => $axis,
            'markings' => $markings,
            'channels' => [
                [
                    'key' => $left,
                    'name' => $label . ' (' . $this->translator->trans('left') . ')',
                    'color' => $leftColor,
                    'filterZero' => true,
                ],
                [
                    'key' => $right,
                    'name' => $label . ' (' . $this->translator->trans('right') . ')',
                    'color' => $rightColor,
                    'filterZero' => true,
                ],
            ],
        ]]);
    }

    public function createPerformanceCondition(ActivityPresentationContext $context, DistanceUnitSystem $distanceUnit, bool $smooth): ActivityChart
    {
        return $this->create($context, 'performancecondition', $distanceUnit, $smooth, [[
            'axis' => [
                'minInterval' => 5,
                'formatter' => [
                    'decimals' => 1,
                ],
            ],
            'markings' => [
                [
                    'axis' => 'y',
                    'from' => 10.5,
                    'to' => 20.5,
                    'color' => 'rgba(50,255,50,0.30)',
                ],
                [
                    'axis' => 'y',
                    'from' => 1.5,
                    'to' => 10.5,
                    'color' => 'rgba(50,255,50,0.15)',
                ],
                [
                    'axis' => 'y',
                    'from' => -1.5,
                    'to' => 1.5,
                    'color' => 'rgba(255,255,50,0.10)',
                ],
                [
                    'axis' => 'y',
                    'from' => -10.5,
                    'to' => -1.5,
                    'color' => 'rgba(255,50,50,0.15)',
                ],
                [
                    'axis' => 'y',
                    'from' => -20.5,
                    'to' => -10.5,
                    'color' => 'rgba(255,50,50,0.30)',
                ],
            ],
            'channels' => [[
                'key' => TrackSeries::PERFORMANCE_CONDITION,
                'name' => $this->translator->trans('Performance condition'),
                'color' => 'rgb(100,0,200)',
                'average' => true,
            ]],
        ]]);
    }

    public function createMuscleOxygenation(ActivityPresentationContext $context, DistanceUnitSystem $distanceUnit, bool $smooth): ActivityChart
    {
        return $this->create($context, 'smo2andthb', $distanceUnit, $smooth, [
            [
                'axis' => [
                    'minInterval' => 10,
                    'formatter' => [
                        'unit' => '%',
                        'decimals' => 0,
                    ],
                ],
                'channels' => [
                    [
                        'key' => TrackSeries::SMO2_0,
                        'name' => $this->translator->trans('SmO2'),
                        'color' => 'rgb(0,204,0)',
                        'average' => true,
                    ],
                    [
                        'key' => TrackSeries::SMO2_1,
                        'name' => $this->translator->trans('SmO2') . ' (2)',
                        'color' => 'rgb(0,204,0)',
                    ],
                ],
            ],
            [
                'axis' => [
                    'minInterval' => 1,
                    'formatter' => [
                        'unit' => 'g/dL',
                        'decimals' => 2,
                    ],
                ],
                'channels' => [
                    [
                        'key' => TrackSeries::THB_0,
                        'name' => $this->translator->trans('THb'),
                        'color' => '#ffa500',
                        'factor' => 0.01,
                        'filterZero' => true,
                        'average' => true,
                    ],
                    [
                        'key' => TrackSeries::THB_1,
                        'name' => $this->translator->trans('THb') . ' (2)',
                        'color' => '#ffa500',
                        'factor' => 0.01,
                        'filterZero' => true,
                    ],
                ],
            ],
        ]);
    }

    /**
     * @param list<array{axis: array{minInterval: int|float, formatter: array{unit?: string, decimals: int}, min?: int|float, max?: int|float, ticks?: list<int>}, channels: list<array{key: string, name: string, color: string, factor?: float, filterZero?: bool, average?: bool}>, markings?: list<array{axis: string, from: int|float, to: int|float, color: string}>}> $groups
     */
    private function create(ActivityPresentationContext $context, string $key, DistanceUnitSystem $distanceUnit, bool $smooth, array $groups): ActivityChart
    {
        $activityId = $context->activity()->id();
        $id = $key . '_' . $activityId;
        $trackdata = $context->trackdata();
        $axisType = null;
        $axes = [];
        $series = [];

        foreach ($groups as $group) {
            $axis = $group['axis'];
            $axisIndex = count($axes);
            $seriesCount = count($series);
            $markings = $group['markings'] ?? [];

            foreach ($group['channels'] as $channel) {
                if (! $trackdata->has($channel['key'])) {
                    continue;
                }

                $collector = new DataCollector($trackdata, $channel['key'], activityView: $context->activityPlotSettings());
                $points = $this->trackData->points($collector);
                $factor = $channel['factor'] ?? 1.0;
                $filterZero = $channel['filterZero'] ?? false;
                $data = [];
                $values = [];

                foreach ($points as [$x, $value]) {
                    if ($filterZero && ($value === null || $value === 0.0)) {
                        continue;
                    }

                    $converted = $value === null ? null : $value * $factor;
                    $data[] = [$x, $converted];

                    if ($converted !== null) {
                        $values[] = $converted;
                    }
                }

                if ($values === []) {
                    continue;
                }

                $axisType ??= $collector->xAxis();
                if ($axisType !== $collector->xAxis()) {
                    continue;
                }

                $seriesMarkings = $markings;
                $markings = [];
                $annotations = [];

                if ($channel['average'] ?? false) {
                    $average = round(array_sum($values) / count($values));
                    $unit = $axis['formatter']['unit'] ?? '';
                    $seriesMarkings[] = [
                        'axis' => 'y',
                        'from' => $average,
                        'color' => 'rgba(0,0,0,0.5)',
                    ];
                    $annotations[] = [
                        'x' => $data[0][0],
                        'y' => $average,
                        'text' => trim($this->translator->trans('avg:') . ' ' . $average . ' ' . $unit),
                    ];
                }

                $series[] = [
                    'name' => $channel['name'],
                    'axis' => $axisIndex,
                    'color' => $channel['color'],
                    'smooth' => $smooth,
                    'data' => $data,
                    'markings' => $seriesMarkings,
                    'annotations' => $annotations,
                ];
            }

            if (count($series) > $seriesCount) {
                $axes[] = [
                    ...$axis,
                    'position' => $axisIndex === 0 ? 'left' : 'right',
                ];
            }
        }

        if ($axisType === null || $axes === []) {
            return new ActivityChart($key, $id, null);
        }

        return new ActivityChart($key, $id, new ChartDefinition(
            $id,
            600,
            190,
            $this->trackData->xAxis($axisType, $distanceUnit),
            $axes,
            $series,
            selection: true,
            route: $this->trackData->route($activityId, $axisType, $this->trackData->routeDistance($context))
        ));
    }
}
