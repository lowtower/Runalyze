<?php

declare(strict_types=1);

namespace App\Component\Chart\Activity;

use App\Component\Activity\ActivityPresentationContext;
use App\Component\Activity\Cadence\AbstractCadence;
use App\Component\Activity\Cadence\Running;
use App\Component\Activity\Data\SwimSeries;
use App\Component\Chart\Activity\Collector\DataCollector;
use App\Component\Chart\Activity\Collector\DataCollectorWithSwimdata;
use App\Component\Chart\ChartColor;
use App\Component\Chart\ChartDefinition;
use App\Component\Configuration\Parameter\DistanceUnitSystem;
use InvalidArgumentException;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class TrackMetricChartFactory
{
    private TrackChartData $trackData;

    public function __construct(
        private TranslatorInterface $translator,
        ?TrackChartData $trackData = null
    ) {
        $this->trackData = $trackData ?? new TrackChartData($translator);
    }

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
                'color' => ChartColor::Purple,
            ],
            [
                'above' => 173,
                'color' => ChartColor::Blue,
            ],
            [
                'above' => 162,
                'color' => ChartColor::Success,
            ],
            [
                'above' => 151,
                'color' => ChartColor::Warning,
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
            ChartColor::Blue,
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
            $this->translator->trans('Stride length'),
            $distanceUnit->strideLengthUnit(),
            2,
            1,
            ChartColor::Blue,
            $averageCentimeters === null ? null : $averageCentimeters * $factor,
            scatter: true
        );
    }

    public function createVerticalRatio(
        ?int $activityId,
        DataCollector $collector,
        ?int $average,
        DistanceUnitSystem $distanceUnit,
        ?DataCollector $routeDistance = null
    ): ActivityChart {
        $points = $this->trackData->points($collector);

        foreach ($points as &$point) {
            if ($point[1] !== null) {
                $point[1] = $point[1] === 0.0 ? null : $point[1] * 0.1;
            }
        }

        unset($point);

        return $this->create(
            'verticalRatio',
            $activityId,
            $collector,
            $distanceUnit,
            $routeDistance,
            $points,
            $this->translator->trans('Vertical ratio'),
            '%',
            1,
            1,
            ChartColor::Blue,
            $average === null ? null : $average * 0.1,
            scatter: true,
            thresholds: [
                [
                    'above' => 10.1,
                    'color' => ChartColor::Error,
                ],
                [
                    'above' => 8.6,
                    'color' => ChartColor::Warning,
                ],
                [
                    'above' => 7.4,
                    'color' => ChartColor::Success,
                ],
                [
                    'above' => 6.1,
                    'color' => ChartColor::Blue,
                ],
            ],
            thresholdFallback: ChartColor::Purple
        );
    }

    public function createVerticalOscillation(
        ?int $activityId,
        DataCollector $collector,
        ?int $average,
        DistanceUnitSystem $distanceUnit,
        ?DataCollector $routeDistance = null
    ): ActivityChart {
        $points = $this->trackData->points($collector);

        foreach ($points as &$point) {
            if ($point[1] !== null) {
                $point[1] = (int) $point[1] * 0.1;
            }
        }

        unset($point);

        return $this->create(
            'verticaloscillation',
            $activityId,
            $collector,
            $distanceUnit,
            $routeDistance,
            $points,
            $this->translator->trans('Vertical oscillation'),
            'cm',
            1,
            1,
            ChartColor::Blue,
            $average === null ? null : $average * 0.1,
            scatter: true,
            thresholds: [
                [
                    'above' => 11.8,
                    'color' => ChartColor::Error,
                ],
                [
                    'above' => 10.0,
                    'color' => ChartColor::Warning,
                ],
                [
                    'above' => 8.3,
                    'color' => ChartColor::Success,
                ],
                [
                    'above' => 6.7,
                    'color' => ChartColor::Blue,
                ],
            ],
            thresholdFallback: ChartColor::Purple
        );
    }

    public function createGroundContact(
        ?int $activityId,
        DataCollector $collector,
        ?int $average,
        DistanceUnitSystem $distanceUnit,
        ?DataCollector $routeDistance = null
    ): ActivityChart {
        return $this->create(
            'groundcontact',
            $activityId,
            $collector,
            $distanceUnit,
            $routeDistance,
            $this->trackData->points($collector),
            $this->translator->trans('Ground contact'),
            'ms',
            0,
            10,
            ChartColor::Blue,
            $average,
            scatter: true,
            thresholds: [
                [
                    'above' => 305,
                    'color' => ChartColor::Error,
                ],
                [
                    'above' => 272,
                    'color' => ChartColor::Warning,
                ],
                [
                    'above' => 240,
                    'color' => ChartColor::Success,
                ],
                [
                    'above' => 208,
                    'color' => ChartColor::Blue,
                ],
            ],
            thresholdFallback: ChartColor::Purple
        );
    }

    public function createGroundContactBalance(
        ?int $activityId,
        DataCollector $collector,
        ?int $average,
        DistanceUnitSystem $distanceUnit,
        ?DataCollector $routeDistance = null
    ): ActivityChart {
        $points = $this->trackData->points($collector);

        foreach ($points as &$point) {
            if ($point[1] !== null) {
                $point[1] = $point[1] === 0.0 ? null : $point[1] * 0.01;
            }
        }

        unset($point);

        return $this->create(
            'groundcontact_balance',
            $activityId,
            $collector,
            $distanceUnit,
            $routeDistance,
            $points,
            $this->translator->trans('Ground contact balance'),
            '%',
            1,
            0.2,
            ChartColor::Blue,
            $average === null ? null : $average * 0.01,
            scatter: true,
            thresholds: [
                [
                    'above' => 52.2,
                    'color' => ChartColor::Error,
                ],
                [
                    'above' => 50.7,
                    'color' => ChartColor::Warning,
                ],
                [
                    'above' => 49.2,
                    'color' => ChartColor::Success,
                ],
                [
                    'above' => 47.7,
                    'color' => ChartColor::Warning,
                ],
            ],
            thresholdFallback: ChartColor::Error
        );
    }

    /**
     * @throws InvalidArgumentException
     */
    public function createSwimming(ActivityPresentationContext $context, string $key, DistanceUnitSystem $distanceUnit): ActivityChart
    {
        [$label, $unit, $average] = match ($key) {
            SwimSeries::STROKE => [$this->translator->trans('Stroke'), $this->translator->trans('strokes'), null],
            SwimSeries::SWOLF => [$this->translator->trans('Swolf'), '', $context->activity()->swolf()],
            SwimSeries::SWOLFCYCLES => [$this->translator->trans('Swolf'), '', null],
            default => throw new InvalidArgumentException('Unknown swimming metric: ' . $key),
        };
        $activityId = $context->activity()->id();
        $id = $key . '_' . $activityId;

        if (! $context->hasSwimdata() || ! $context->hasTrackdata()) {
            return new ActivityChart($key, $id, null);
        }

        $swimdata = $context->swimdata();
        $trackdata = $context->trackdata();
        if (! $swimdata->has($key) || $swimdata->num() !== $trackdata->num()) {
            return new ActivityChart($key, $id, null);
        }

        $collector = new DataCollectorWithSwimdata($trackdata, $key, $swimdata, activityView: $context->activityPlotSettings());

        return $this->create(
            $key,
            $activityId,
            $collector,
            $distanceUnit,
            $this->trackData->routeDistance($context),
            $this->trackData->points($collector),
            $label,
            $unit,
            0,
            10,
            ChartColor::Blue,
            $average,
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
            $this->translator->trans('Respiration rate'),
            'brpm',
            1,
            10,
            ChartColor::Purple,
            null,
            smooth: $smooth,
            extrema: true
        );
    }

    /**
     * @param list<array{int|float, float|null}> $points
     * @param list<array{above: int|float, color: ChartColor}> $thresholds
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
        int|float $minInterval,
        ChartColor $color,
        ?float $average,
        bool $scatter = false,
        bool $smooth = false,
        bool $extrema = false,
        array $thresholds = [],
        ChartColor $thresholdFallback = ChartColor::Error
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
            'text' => $this->translator->trans('avg:') . ' ' . $average . ' ' . $unit,
            'align' => 'left',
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
                'pointColorFallback' => $thresholdFallback,
                'markings' => [[
                    'axis' => 'y',
                    'from' => $average,
                    'color' => ChartColor::Primary,
                ]],
                'annotations' => $annotations,
            ]],
            showLegend: false,
            selection: true,
            route: $this->trackData->route($activityId, $axisType, $routeDistance)
        ));
    }
}
