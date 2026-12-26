<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Cadence\AbstractCadence;
use Runalyze\Bundle\CoreBundle\Component\Activity\Cadence\Running;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\SwimSeries;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollector;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollectorWithSwimdata;
use Runalyze\Bundle\CoreBundle\Component\Chart\ChartDefinition;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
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
            $this->translator->trans('Stride length'),
            $distanceUnit->strideLengthUnit(),
            2,
            1,
            'rgb(41,128,185)',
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
            'rgb(200,100,0)',
            $average === null ? null : $average * 0.1,
            scatter: true,
            thresholds: [
                [
                    'above' => 10.1,
                    'color' => '#E74C3C',
                ],
                [
                    'above' => 8.6,
                    'color' => '#E67E22',
                ],
                [
                    'above' => 7.4,
                    'color' => '#27AE60',
                ],
                [
                    'above' => 6.1,
                    'color' => '#2980B9',
                ],
            ],
            thresholdFallback: '#8E44AD'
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
            'rgb(200,100,0)',
            $average === null ? null : $average * 0.1,
            scatter: true,
            thresholds: [
                [
                    'above' => 11.8,
                    'color' => '#E74C3C',
                ],
                [
                    'above' => 10.0,
                    'color' => '#E67E22',
                ],
                [
                    'above' => 8.3,
                    'color' => '#27AE60',
                ],
                [
                    'above' => 6.7,
                    'color' => '#2980B9',
                ],
            ],
            thresholdFallback: '#8E44AD'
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
            'rgb(200,100,0)',
            $average,
            scatter: true,
            thresholds: [
                [
                    'above' => 305,
                    'color' => '#E74C3C',
                ],
                [
                    'above' => 272,
                    'color' => '#E67E22',
                ],
                [
                    'above' => 240,
                    'color' => '#27AE60',
                ],
                [
                    'above' => 208,
                    'color' => '#2980B9',
                ],
            ],
            thresholdFallback: '#8E44AD'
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
            'rgb(200,100,0)',
            $average === null ? null : $average * 0.01,
            scatter: true,
            thresholds: [
                [
                    'above' => 52.2,
                    'color' => '#E74C3C',
                ],
                [
                    'above' => 50.7,
                    'color' => '#E67E22',
                ],
                [
                    'above' => 49.2,
                    'color' => '#27AE60',
                ],
                [
                    'above' => 47.7,
                    'color' => '#E67E22',
                ],
            ],
            thresholdFallback: '#E74C3C'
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
            'rgb(41,128,185)',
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
            $this->translator->trans('Atemfrequenz'),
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
        int|float $minInterval,
        string $color,
        ?float $average,
        bool $scatter = false,
        bool $smooth = false,
        bool $extrema = false,
        array $thresholds = [],
        string $thresholdFallback = '#E74C3C'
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
