<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity;

use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollector;
use Runalyze\Bundle\CoreBundle\Component\Chart\ChartDefinition;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\TemperatureUnit;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class TemperatureChartFactory
{
    private TrackChartData $trackData;

    public function __construct(
        private TranslatorInterface $translator,
        ?TrackChartData $trackData = null
    ) {
        $this->trackData = $trackData ?? new TrackChartData($translator);
    }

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
        $points = $this->trackData->points($collector);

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
        $xAxis = $this->trackData->xAxis($axisType, $distanceUnit);
        $route = $this->trackData->route($activityId, $axisType, $routeDistance);

        return new ActivityChart($key, $id, new ChartDefinition($id, 600, 190, $xAxis, [[
            'minInterval' => 10,
            'formatter' => [
                'unit' => $unit,
                'decimals' => 1,
            ],
        ]], [[
            'name' => $this->translator->trans('Temperature'),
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
                'text' => $this->translator->trans('avg:') . ' ' . $average . ' ' . $unit,
            ]],
        ]], showLegend: false, selection: true, route: $route));
    }
}
