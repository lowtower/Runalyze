<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollector;
use Runalyze\Bundle\CoreBundle\Component\Chart\ChartDefinition;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Calculation\Math\MovingAverage\Cumulative;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceInTimeFormatUnit;
use Runalyze\Metrics\Velocity\Unit\AbstractPaceUnit;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Runalyze\Profile\Sport\SportProfile;
use Runalyze\Sports\Running\GradeAdjustedPace\Algorithm\Minetti;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class PaceChartFactory
{
    private TrackChartData $trackData;

    public function __construct(
        private TranslatorInterface $translator,
        ?TrackChartData $trackData = null,
        private PaceChartAxis $paceAxis = new PaceChartAxis(),
        private HampelFilter $outlierFilter = new HampelFilter()
    ) {
        $this->trackData = $trackData ?? new TrackChartData($translator);
    }

    public function create(
        ActivityPresentationContext $context,
        DistanceUnitSystem $distanceUnit,
        bool $smooth,
        string $mode,
        bool $ignoreOutliers,
        ?int $minimumSeconds = null,
        ?int $maximumSeconds = null
    ): ActivityChart {
        $key = 'pace';
        $activityId = $context->activity()->id();
        $id = $key . '_' . $activityId;
        $definition = $this->pace($context, $smooth, $mode, $ignoreOutliers, $minimumSeconds, $maximumSeconds, true);
        if ($definition === null) {
            return new ActivityChart($key, $id, null);
        }

        $axisType = $definition['axisType'];

        return new ActivityChart($key, $id, new ChartDefinition(
            $id,
            600,
            190,
            $this->trackData->xAxis($axisType, $distanceUnit),
            [$definition['axis']],
            $definition['series'],
            selection: true,
            route: $this->trackData->route($activityId, $axisType, $this->trackData->routeDistance($context))
        ));
    }

    /**
     * @return array{axisType: int, axis: array<string, mixed>, series: list<array{name: string, color: string, smooth: bool, visible: bool, data: list<array{int|float, float|null}>}>}|null
     */
    public function pace(
        ActivityPresentationContext $context,
        bool $smooth,
        string $mode,
        bool $ignoreOutliers,
        ?int $minimumSeconds = null,
        ?int $maximumSeconds = null,
        bool $includeAverage = false
    ): ?array {
        $trackdata = $context->trackdata();
        if (! $trackdata->has(Trackdata::PACE)) {
            return null;
        }

        $unit = $context->sport()->getSpeedUnit();
        $collector = new DataCollector($trackdata, Trackdata::PACE, activityView: $context->activityPlotSettings());
        $axisType = $collector->xAxis();
        $points = $this->points($collector, $unit);

        if ($ignoreOutliers) {
            $points = array_map(
                static fn (array $point, ?float $value): array => [$point[0], $value],
                $points,
                $this->outlierFilter->filter(array_column($points, 1))
            );
        }

        $values = array_values(array_filter(array_column($points, 1), static fn (?float $value): bool => $value !== null));
        if ($values === []) {
            return null;
        }

        $series = [[
            'name' => $this->translator->trans('Pace'),
            'color' => 'rgb(0,0,136)',
            'smooth' => $smooth,
            'visible' => true,
            'data' => $points,
        ]];

        if ($includeAverage) {
            $average = new Cumulative($trackdata->pace(), $trackdata->distance() ?? []);
            $average->calculate();
            $series[] = [
                'name' => $this->translator->trans('Moving average'),
                'color' => 'rgb(200,200,255)',
                'smooth' => $smooth,
                'visible' => false,
                'data' => $this->calculatedPoints($context, $trackdata, $average->movingAverage(), $unit),
            ];
        }

        if ($context->sport()->getInternalProfileEnum() === SportProfile::RUNNING) {
            $gradient = $this->trackData->gradientValues($context);
            if ($gradient !== []) {
                $algorithm = new Minetti();
                $gap = $trackdata->pace();

                foreach ($gap as $index => &$value) {
                    $value = (float) $value * $algorithm->getTimeFactor($gradient[$index] / 100.0);
                }

                unset($value);

                $series[] = [
                    'name' => $this->translator->trans('Grade adjusted pace') . ' (beta)',
                    'color' => 'rgb(100,184,100)',
                    'smooth' => $smooth,
                    'visible' => false,
                    'data' => $this->calculatedPoints($context, $trackdata, $gap, $unit),
                ];
            }
        }

        return [
            'axisType' => $axisType,
            'axis' => $this->paceAxis->create($unit, $values, $mode, $ignoreOutliers, $minimumSeconds, $maximumSeconds),
            'series' => $series,
        ];
    }

    /**
     * @param array<int, mixed> $values
     * @return list<array{int|float, float|null}>
     */
    private function calculatedPoints(ActivityPresentationContext $context, Trackdata $trackdata, array $values, AbstractPaceUnit $unit): array
    {
        $trackdata = clone $trackdata;
        $trackdata->setTheoreticalPace($values);

        return $this->points(new DataCollector($trackdata, Trackdata::PACE, activityView: $context->activityPlotSettings()), $unit);
    }

    /**
     * @return list<array{int|float, float|null}>
     */
    private function points(DataCollector $collector, AbstractPaceUnit $unit): array
    {
        $points = $this->trackData->points($collector);
        foreach ($points as &$point) {
            $value = $point[1];

            if ($value === null || $value < 0.0) {
                $point[1] = null;
            } elseif ($unit instanceof AbstractPaceInTimeFormatUnit) {
                $point[1] = $value === 0.0 ? 3600000.0 : 1000 * round($unit->fromBaseUnit($value));
            } else {
                $point[1] = $value === 0.0 ? 0.0 : round($unit->fromBaseUnit($value), 1);
            }
        }

        unset($point);

        return $points;
    }
}
