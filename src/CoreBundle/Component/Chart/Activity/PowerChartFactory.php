<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity;

use Runalyze\Bundle\CoreBundle\Component\Chart\ChartDefinition;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Runalyze\Parameter\Application\DistanceUnitSystem;
use Runalyze\View\Activity\Context;
use Runalyze\View\Activity\Plot\Series\DataCollector;

final readonly class PowerChartFactory
{
    public function __construct(
        private TrackChartData $trackData = new TrackChartData()
    ) {}

    public function create(Context $context, DistanceUnitSystem $distanceUnit, bool $smooth): ActivityChart
    {
        $key = 'power';
        $activityId = $context->activity()->id();
        $id = $key . '_' . $activityId;
        $trackdata = $context->trackdata();

        if (! $trackdata->has(Trackdata::POWER)) {
            return new ActivityChart($key, $id, null);
        }

        $power = new DataCollector($trackdata, Trackdata::POWER);
        $points = $this->trackData->points($power);
        $axisType = $power->xAxis();
        $axes = [];
        $series = [];

        $elevation = $this->trackData->elevation($context);
        if ($elevation instanceof DataCollector && $elevation->xAxis() === $axisType) {
            $elevationPoints = $this->trackData->points($elevation);

            foreach ($elevationPoints as &$point) {
                if ($point[1] !== null && $distanceUnit->isImperial()) {
                    $point[1] = round($point[1] * DistanceUnitSystem::FEET_MULTIPLIER / 1000);
                }
            }

            unset($point);

            $values = array_values(array_filter(array_column($elevationPoints, 1), static fn (?float $value): bool => $value !== null));
            if ($values !== []) {
                $axes[] = [
                    ...$this->elevationLimits(min($values), max($values)),
                    'formatter' => [
                        'unit' => $distanceUnit->elevationUnit(),
                        'decimals' => 0,
                    ],
                ];
                $series[] = [
                    'name' => __('Elevation'),
                    'axis' => 0,
                    'color' => 'rgb(227,217,187)',
                    'fillOpacity' => 0.7,
                    'smooth' => $smooth,
                    'data' => $elevationPoints,
                ];
            }
        }

        if (! array_any($points, static fn (array $point): bool => $point[1] !== null) && $series === []) {
            return new ActivityChart($key, $id, null);
        }

        $hasElevation = $series !== [];
        $gradient = $this->trackData->gradient($context);
        if ($gradient instanceof DataCollector && $gradient->xAxis() === $axisType) {
            $series[] = [
                'name' => __('Gradient'),
                'axis' => count($axes),
                'color' => 'rgb(127,127,127)',
                'auxiliary' => true,
                'data' => $this->trackData->points($gradient),
            ];
            $axes[] = [
                'show' => false,
                'formatter' => [
                    'unit' => '%',
                    'decimals' => 1,
                ],
            ];
        }

        $series[] = [
            'name' => __('Power'),
            'axis' => count($axes),
            'color' => 'rgb(0,136,0)',
            'smooth' => $smooth,
            'data' => $points,
        ];
        $axes[] = [
            'position' => $hasElevation ? 'right' : 'left',
            'minInterval' => 10,
            'formatter' => [
                'unit' => 'W',
                'decimals' => 0,
            ],
        ];

        foreach ([Trackdata::TIME, Trackdata::DISTANCE] as $trackKey) {
            if (! $trackdata->has($trackKey)) {
                continue;
            }

            $collector = new DataCollector($trackdata, $trackKey);
            if ($collector->xAxis() !== $axisType) {
                continue;
            }

            $isTime = $trackKey === Trackdata::TIME;
            $series[] = [
                'name' => $isTime ? __('Time') : __('Distance'),
                'axis' => count($axes),
                'color' => 'rgba(255,255,255,0)',
                'auxiliary' => true,
                'data' => $this->trackData->points($collector),
            ];
            $axes[] = [
                'show' => false,
                'formatter' => $isTime ? [
                    'kind' => 'duration',
                    'factor' => 1000,
                ] : [
                    'factor' => $distanceUnit->distanceToPreferredUnitFactor(),
                    'unit' => $distanceUnit->distanceUnit(),
                    'decimals' => 2,
                ],
            ];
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

    /**
     * @return array{min: float, max: float, minInterval: float}
     */
    private function elevationLimits(float $min, float $max): array
    {
        if ($max - $min <= 50.0) {
            $min -= 20.0;
            $max += 20.0;
        }

        $difference = $max - $min;
        $factor = min(10.0, 10 ** (round(log10($difference)) - 1));
        $scaledMinimum = $min / $factor - 0.02 * $difference;

        return [
            'min' => floor($min > 0.0 ? max(0.0, $scaledMinimum) : $scaledMinimum) * $factor,
            'max' => ceil($max / $factor + 0.02 * $difference) * $factor,
            'minInterval' => $factor,
        ];
    }
}
