<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollector;
use Runalyze\Bundle\CoreBundle\Component\Chart\ChartDefinition;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\HeartRateUnit;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class HeartRateChartFactory
{
    private TrackChartData $trackData;

    public function __construct(
        private TranslatorInterface $translator,
        ?TrackChartData $trackData = null
    ) {
        $this->trackData = $trackData ?? new TrackChartData($translator);
    }

    public function create(
        ActivityPresentationContext $context,
        HeartRateUnit $unit,
        ?int $maximum,
        ?int $resting,
        DistanceUnitSystem $distanceUnit,
        bool $smooth
    ): ActivityChart {
        $key = 'heartrate';
        $activityId = $context->activity()->id();
        $id = $key . '_' . $activityId;
        $definition = $this->heartRate($context, $unit, $maximum, $resting, $smooth, true);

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
            [$definition['series']],
            showLegend: false,
            selection: true,
            route: $this->trackData->route($activityId, $axisType, $this->trackData->routeDistance($context))
        ));
    }

    /**
     * @return array{axisType: int, axis: array<string, mixed>, series: array{name: string, color: string, smooth: bool, data: list<array{int|float, float|null}>, markings: list<array{axis: string, from: int|float, to?: int|float, color: string}>, annotations: list<array{x: int|float, y: int|float, text: string}>}}|null
     */
    public function heartRate(
        ActivityPresentationContext $context,
        HeartRateUnit $unit,
        ?int $maximum,
        ?int $resting,
        bool $smooth,
        bool $showAverage = false
    ): ?array {
        $trackdata = clone $context->trackdata();
        if (! $trackdata->has(TrackSeries::HEARTRATE)) {
            return null;
        }

        $data = $trackdata->get(TrackSeries::HEARTRATE);
        $last = null;
        foreach ($data as &$value) {
            if (is_numeric($value) && is_finite((float) $value) && $value > 0) {
                $last = $value;
            }

            $value = $last;
        }

        unset($value);

        if ($last === null) {
            return null;
        }

        $trackdata->set(TrackSeries::HEARTRATE, $data);
        $collector = new DataCollector($trackdata, TrackSeries::HEARTRATE, activityView: $context->activityPlotSettings());
        $points = $this->trackData->points($collector);
        $percentage = false;
        $offset = 0;
        $factor = 1.0;

        if (! $unit->isBPM() && $maximum !== null && $maximum > 0) {
            $percentage = true;
            if ($unit->isHRreserve() && $resting !== null && $resting > 0 && $resting < $maximum) {
                $offset = $resting;
            }

            $factor = 100 / ($maximum - $offset);
        }

        foreach ($points as &$point) {
            $point[1] = $point[1] !== null && $point[1] > 0 ? ((int) $point[1] - $offset) * $factor : null;
        }

        unset($point);

        $values = array_values(array_filter(array_column($points, 1), static fn (?float $value): bool => $value !== null));
        if ($values === []) {
            return null;
        }

        $unitLabel = $percentage ? '%' : 'bpm';
        $zoneMaximum = $percentage ? 100 : ($maximum ?? 0);
        $axisMaximum = max($zoneMaximum, 10 * ceil(max($values) / 10));
        $axisMinimum = min(10 * floor(min($values) / 10), $axisMaximum - 10);
        $markings = [];
        $annotations = [];

        if ($zoneMaximum > 0) {
            foreach ([0.3, 0.2, 0.1, 0.05] as $index => $opacity) {
                $markings[] = [
                    'axis' => 'y',
                    'from' => $zoneMaximum * (100 - 10 * $index) / 100,
                    'to' => $zoneMaximum * (90 - 10 * $index) / 100,
                    'color' => 'rgba(255,100,100,' . $opacity . ')',
                ];
            }
        }

        if ($showAverage) {
            $recorded = $context->activity()->hrAvg();
            $average = round($recorded !== null && $recorded > 0 ? ($recorded - $offset) * $factor : array_sum($values) / count($values));
            $markings[] = [
                'axis' => 'y',
                'from' => $average,
                'color' => 'rgba(0,0,0,0.5)',
            ];
            $annotations[] = [
                'x' => $points[0][0],
                'y' => $average,
                'text' => $this->translator->trans('avg:') . ' ' . $average . ' ' . $unitLabel,
            ];
        }

        return [
            'axisType' => $collector->xAxis(),
            'axis' => [
                'min' => $axisMinimum,
                'max' => $axisMaximum,
                'minInterval' => 5,
                'formatter' => [
                    'unit' => $unitLabel,
                    'decimals' => 0,
                ],
            ],
            'series' => [
                'name' => $this->translator->trans('Heartrate'),
                'color' => 'rgb(136,0,0)',
                'smooth' => $smooth,
                'data' => $points,
                'markings' => $markings,
                'annotations' => $annotations,
            ],
        ];
    }
}
