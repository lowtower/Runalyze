<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity;

use Runalyze\Bundle\CoreBundle\Component\Chart\ChartDefinition;
use Runalyze\Parameter\Application\DistanceUnitSystem;
use Runalyze\Parameter\Application\TemperatureUnit;
use Runalyze\View\Activity\Plot\Series\DataCollector;

final readonly class TemperatureChartFactory
{
    public function create(
        ?int $activityId,
        DataCollector $collector,
        TemperatureUnit $temperatureUnit,
        DistanceUnitSystem $distanceUnit,
        bool $smooth,
        ?DataCollector $routeDistance = null
    ): ActivityChart {
        $key = 'temperature';
        $id = $key . '_' . $activityId;
        $points = $this->points($collector);

        $sum = 0.0;
        $count = 0;

        foreach ($points as &$point) {
            if ($point[1] !== null) {
                if ($temperatureUnit->isFahrenheit()) {
                    $point[1] = round($point[1] * 1.8 + 32.0, 1);
                }

                $sum += $point[1];
                ++$count;
            }
        }

        unset($point);

        if ($count === 0) {
            return new ActivityChart($key, $id, null);
        }

        $unit = (string) $temperatureUnit->unit();
        $average = round($sum / $count, 1);
        $axisType = $collector->xAxis();
        $xAxis = match ($axisType) {
            DataCollector::X_AXIS_TIME => [
                'formatter' => [
                    'kind' => 'duration',
                ],
            ],
            DataCollector::X_AXIS_DISTANCE => [
                'formatter' => [
                    'factor' => $distanceUnit->distanceToPreferredUnitFactor(),
                    'unit' => $distanceUnit->distanceUnit(),
                ],
            ],
            default => [
                'show' => false,
            ],
        };

        $route = null;
        if ($activityId !== null && $activityId > 0 && $routeDistance instanceof DataCollector && $routeDistance->xAxis() === $axisType) {
            $route = match ($axisType) {
                DataCollector::X_AXIS_TIME => [
                    'activityId' => $activityId,
                    'mode' => 'time',
                    'distanceByTime' => $this->points($routeDistance),
                ],
                DataCollector::X_AXIS_DISTANCE => [
                    'activityId' => $activityId,
                    'mode' => 'distance',
                ],
                default => null,
            };
        }

        return new ActivityChart($key, $id, new ChartDefinition($id, 600, 190, $xAxis, [[
            'minInterval' => 10,
            'formatter' => [
                'unit' => $unit,
                'decimals' => 1,
            ],
        ]], [[
            'name' => __('Temperature'),
            'color' => 'rgb(100,0,200)',
            'smooth' => $smooth,
            'data' => $points,
            'markings' => [[
                'axis' => 'y',
                'from' => $average,
                'color' => 'rgba(0,0,0,0.5)',
            ]],
            'annotations' => [[
                'x' => $points[0][0],
                'y' => $average,
                'text' => __('avg:') . ' ' . $average . ' ' . $unit,
            ]],
        ]], showLegend: false, selection: true, route: $route));
    }

    /**
     * @return list<array{int|float, float|null}>
     */
    private function points(DataCollector $collector): array
    {
        $data = $collector->data();
        ksort($data, SORT_NUMERIC);
        $points = [];

        foreach ($data as $x => $value) {
            $coordinate = is_int($x) ? $x : (float) $x;
            $points[] = [$coordinate, is_numeric($value) && is_finite((float) $value) ? (float) $value : null];
        }

        return $points;
    }
}
