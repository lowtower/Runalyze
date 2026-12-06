<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity;

use Runalyze\Bundle\CoreBundle\Component\Chart\ChartDefinition;
use Runalyze\Data\Cadence\AbstractCadence;
use Runalyze\Data\Cadence\Running;
use Runalyze\Parameter\Application\DistanceUnitSystem;
use Runalyze\View\Activity\Plot\Series\DataCollector;

final readonly class TrackMetricChartFactory
{
    public function __construct(
        private TrackChartData $trackData = new TrackChartData()
    ) {}

    public function createCadence(
        ?int $activityId,
        DataCollector $collector,
        AbstractCadence $cadence,
        ?int $average,
        DistanceUnitSystem $distanceUnit,
        ?DataCollector $routeDistance = null
    ): ActivityChart {
        $points = $this->trackData->points($collector);

        foreach ($points as &$point) {
            $point[1] = $cadence->useFactor($point[1] === null ? null : (int) $point[1]);
        }

        unset($point);

        $thresholds = $cadence instanceof Running ? [
            [
                'above' => 185,
                'color' => '#8E44AD',
            ],
            [
                'above' => 173,
                'color' => '#2980B9',
            ],
            [
                'above' => 162,
                'color' => '#27AE60',
            ],
            [
                'above' => 151,
                'color' => '#E67E22',
            ],
        ] : [];

        return $this->create(
            'cadence',
            $activityId,
            $collector,
            $distanceUnit,
            $routeDistance,
            $points,
            $cadence->label(),
            $cadence->unitAsString(),
            0,
            10,
            'rgb(41,128,185)',
            $cadence->useFactor($average),
            scatter: true,
            thresholds: $thresholds
        );
    }

    public function createStrideLength(
        ?int $activityId,
        DataCollector $collector,
        ?int $averageCentimeters,
        DistanceUnitSystem $distanceUnit,
        ?DataCollector $routeDistance = null
    ): ActivityChart {
        $factor = $distanceUnit->isImperial() ? DistanceUnitSystem::FEET_MULTIPLIER / 1000 / 100 : 1 / 100;
        $points = $this->trackData->points($collector);

        foreach ($points as &$point) {
            if ($point[1] !== null) {
                $point[1] *= $factor;
            }
        }

        unset($point);

        return $this->create(
            'stridelength',
            $activityId,
            $collector,
            $distanceUnit,
            $routeDistance,
            $points,
            __('Stride length'),
            $distanceUnit->strideLengthUnit(),
            2,
            1,
            'rgb(41,128,185)',
            $averageCentimeters === null ? null : $averageCentimeters * $factor,
            scatter: true
        );
    }

    public function createRespirationRate(
        ?int $activityId,
        DataCollector $collector,
        DistanceUnitSystem $distanceUnit,
        bool $smooth,
        ?DataCollector $routeDistance = null
    ): ActivityChart {
        return $this->create(
            'respirationrate',
            $activityId,
            $collector,
            $distanceUnit,
            $routeDistance,
            $this->trackData->points($collector),
            __('Atemfrequenz'),
            'brpm',
            1,
            10,
            'rgb(100,0,200)',
            null,
            smooth: $smooth,
            extrema: true
        );
    }

    /**
     * @param list<array{int|float, float|null}> $points
     * @param list<array{above: int|float, color: string}> $thresholds
     */
    private function create(
        string $key,
        ?int $activityId,
        DataCollector $collector,
        DistanceUnitSystem $distanceUnit,
        ?DataCollector $routeDistance,
        array $points,
        string $label,
        string $unit,
        int $decimals,
        int $minInterval,
        string $color,
        ?float $average,
        bool $scatter = false,
        bool $smooth = false,
        bool $extrema = false,
        array $thresholds = []
    ): ActivityChart {
        $id = $key . '_' . $activityId;
        $sum = 0.0;
        $count = 0;
        $minimum = null;
        $maximum = null;

        foreach ($points as [$x, $value]) {
            if ($value === null) {
                continue;
            }

            $sum += $value;
            ++$count;

            if ($minimum === null || $value < $minimum[1]) {
                $minimum = [$x, $value];
            }

            if ($maximum === null || $value > $maximum[1]) {
                $maximum = [$x, $value];
            }
        }

        if ($count === 0) {
            return new ActivityChart($key, $id, null);
        }

        $average = round($average ?? $sum / $count, $decimals);
        $annotations = [[
            'x' => $points[0][0],
            'y' => $average,
            'text' => __('avg:') . ' ' . $average . ' ' . $unit,
        ]];

        if ($extrema && $minimum !== null && $maximum !== null) {
            foreach ([$maximum, $minimum] as [$x, $value]) {
                $annotations[] = [
                    'x' => $x,
                    'y' => $value,
                    'text' => round($value) . $unit,
                ];
            }
        }

        $axisType = $collector->xAxis();

        return new ActivityChart($key, $id, new ChartDefinition(
            $id,
            600,
            190,
            $this->trackData->xAxis($axisType, $distanceUnit),
            [[
                'minInterval' => $minInterval,
                'formatter' => [
                    'unit' => $unit,
                    'decimals' => $decimals,
                ],
            ]],
            [[
                'name' => $label,
                'type' => $scatter ? 'scatter' : 'line',
                'color' => $color,
                'symbolSize' => 4,
                'smooth' => ! $scatter && $smooth,
                'data' => $points,
                'pointColorThresholds' => $thresholds,
                'pointColorFallback' => '#E74C3C',
                'markings' => [[
                    'axis' => 'y',
                    'from' => $average,
                    'color' => 'rgba(0,0,0,0.5)',
                ]],
                'annotations' => $annotations,
            ]],
            showLegend: false,
            selection: true,
            route: $this->trackData->route($activityId, $axisType, $routeDistance)
        ));
    }
}
