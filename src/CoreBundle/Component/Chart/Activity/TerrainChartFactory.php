<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\ElevationProfileCalculator;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollector;
use Runalyze\Bundle\CoreBundle\Component\Chart\ChartDefinition;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\ElevationMethod;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class TerrainChartFactory
{
    private TrackChartData $trackData;

    public function __construct(
        private TranslatorInterface $translator,
        ?TrackChartData $trackData = null
    ) {
        $this->trackData = $trackData ?? new TrackChartData($translator);
    }

    public function create(ActivityPresentationContext $context, DistanceUnitSystem $distanceUnit, bool $smooth): ActivityChart
    {
        $key = 'elevation';
        $activityId = $context->activity()->id();
        $id = $key . '_' . $activityId;
        $elevation = $this->elevation($context, $distanceUnit, $smooth);
        $gradient = $this->gradient($context, $smooth);
        $axes = [];
        $series = [];
        $axisType = $elevation['axisType'] ?? $gradient['axisType'] ?? DataCollector::X_AXIS_INDEX;

        if ($elevation !== null) {
            $axes[] = $elevation['axis'];
            $series[] = $elevation['series'];
        }

        if ($gradient !== null && $gradient['axisType'] === $axisType) {
            $series[] = [
                ...$gradient['series'],
                'axis' => count($axes),
            ];
            $axes[] = [
                ...$gradient['axis'],
                'position' => $elevation === null ? 'left' : 'right',
            ];
        }

        if ($series === []) {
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

    public function createAlgorithms(ActivityPresentationContext $context, DistanceUnitSystem $distanceUnit, int $threshold): ActivityChart
    {
        $key = 'elevation-algorithms';
        $activityId = $context->activity()->id();
        $id = $key . '_' . $activityId;
        $elevation = $this->elevation($context, $distanceUnit, false);

        if ($elevation === null) {
            return new ActivityChart($key, $id, null);
        }

        $axisType = $elevation['axisType'];
        $series = [$elevation['series']];
        $route = $context->route();
        $trackdata = $context->trackdata();

        if ($route->hasCorrectedElevations() && $route->hasOriginalElevations()) {
            $original = $this->elevation($context, $distanceUnit, false, true);
            if ($original !== null) {
                $series[] = [
                    ...$original['series'],
                    'name' => $this->translator->trans('Original data'),
                    'color' => '#ccc',
                    'fillOpacity' => 0.0,
                ];
            }
        }

        foreach ([
            ElevationMethod::THRESHOLD => [$this->translator->trans('Threshold'), '#008'],
            ElevationMethod::DOUGLAS_PEUCKER => [$this->translator->trans('Douglas-Peucker'), '#800'],
            ElevationMethod::REUMANN_WITKAM => [$this->translator->trans('Reumann-Witkam'), '#080'],
        ] as $method => [$name, $color]) {
            $parameter = new ElevationMethod($this->translator);
            $parameter->set($method);

            $calculator = new ElevationProfileCalculator($route->elevations(), $parameter, $threshold);
            $calculator->calculate();
            $strategy = $calculator->strategy();
            $smoothed = $strategy->smoothedData();
            $points = [];

            foreach ($strategy->smoothingIndices() as $i => $index) {
                $index = min($index, $trackdata->num() - 1);
                $x = match ($axisType) {
                    DataCollector::X_AXIS_DISTANCE => (float) $trackdata->at($index, TrackSeries::DISTANCE),
                    DataCollector::X_AXIS_TIME => 1000 * (int) $trackdata->at($index, TrackSeries::TIME),
                    default => $index,
                };
                $value = (float) $smoothed[$i];
                if ($distanceUnit->isImperial()) {
                    $value = round($value * DistanceUnitSystem::FEET_MULTIPLIER / 1000);
                }

                $points[(string) $x] = [$x, $value];
            }

            $series[] = [
                'name' => $name,
                'color' => $color,
                'smooth' => false,
                'data' => array_values($points),
            ];
        }

        $values = [];
        foreach ($series as $item) {
            foreach ($item['data'] as [, $value]) {
                if ($value !== null) {
                    $values[] = $value;
                }
            }
        }

        return new ActivityChart($key, $id, new ChartDefinition(
            $id,
            600,
            190,
            $this->trackData->xAxis($axisType, $distanceUnit),
            [[
                ...$elevation['axis'],
                ...($values === [] ? [] : $this->elevationLimits(min($values), max($values))),
            ]],
            $series,
            selection: true,
            route: $this->trackData->route($activityId, $axisType, $this->trackData->routeDistance($context))
        ));
    }

    /**
     * @return array{axisType: int, axis: array<string, mixed>, series: array{name: string, color: string, fillOpacity: float, smooth: bool, data: list<array{int|float, float|null}>}}|null
     */
    public function elevation(ActivityPresentationContext $context, DistanceUnitSystem $distanceUnit, bool $smooth, bool $forceOriginal = false): ?array
    {
        $collector = $this->trackData->elevation($context, $forceOriginal);
        if (! $collector instanceof DataCollector) {
            return null;
        }

        $points = $this->trackData->points($collector);

        foreach ($points as &$point) {
            if ($point[1] !== null && $distanceUnit->isImperial()) {
                $point[1] = round($point[1] * DistanceUnitSystem::FEET_MULTIPLIER / 1000);
            }
        }

        unset($point);

        $values = array_values(array_filter(array_column($points, 1), static fn (?float $value): bool => $value !== null));
        if ($values === []) {
            return null;
        }

        return [
            'axisType' => $collector->xAxis(),
            'axis' => [
                ...$this->elevationLimits(min($values), max($values)),
                'formatter' => [
                    'unit' => $distanceUnit->elevationUnit(),
                    'decimals' => 0,
                ],
            ],
            'series' => [
                'name' => $this->translator->trans('Elevation'),
                'color' => 'rgb(227,217,187)',
                'fillOpacity' => 0.7,
                'smooth' => $smooth,
                'data' => $points,
            ],
        ];
    }

    /**
     * @return array{axisType: int, axis: array<string, mixed>, series: array{name: string, color: string, smooth: bool, data: list<array{int|float, float|null}>}}|null
     */
    public function gradient(ActivityPresentationContext $context, bool $smooth = false): ?array
    {
        $collector = $this->trackData->gradient($context);
        if (! $collector instanceof DataCollector) {
            return null;
        }

        return [
            'axisType' => $collector->xAxis(),
            'axis' => [
                'minInterval' => 1,
                'formatter' => [
                    'unit' => '%',
                    'decimals' => 1,
                ],
            ],
            'series' => [
                'name' => $this->translator->trans('Gradient'),
                'color' => 'rgb(127,127,127)',
                'smooth' => $smooth,
                'data' => $this->trackData->points($collector),
            ],
        ];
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
