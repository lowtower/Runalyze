<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Chart\Activity\Collector\DataCollector;
use Runalyze\Bundle\CoreBundle\Component\Chart\ChartDefinition;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Model\Trackdata\Entity as Trackdata;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class PowerChartFactory
{
    private TrackChartData $trackData;

    private TerrainChartFactory $terrainCharts;

    public function __construct(
        private TranslatorInterface $translator,
        ?TrackChartData $trackData = null,
        ?TerrainChartFactory $terrainCharts = null
    ) {
        $this->trackData = $trackData ?? new TrackChartData($translator);
        $this->terrainCharts = $terrainCharts ?? new TerrainChartFactory($translator);
    }

    public function create(ActivityPresentationContext $context, DistanceUnitSystem $distanceUnit, bool $smooth): ActivityChart
    {
        $key = 'power';
        $activityId = $context->activity()->id();
        $id = $key . '_' . $activityId;
        $trackdata = $context->trackdata();

        if (! $trackdata->has(Trackdata::POWER)) {
            return new ActivityChart($key, $id, null);
        }

        $power = new DataCollector($trackdata, Trackdata::POWER, $this->translator, activityView: $context->activityPlotSettings());
        $points = $this->trackData->points($power);
        $axisType = $power->xAxis();
        $axes = [];
        $series = [];

        $elevation = $this->terrainCharts->elevation($context, $distanceUnit, $smooth);
        if ($elevation !== null && $elevation['axisType'] === $axisType) {
            $axes[] = $elevation['axis'];
            $series[] = [
                ...$elevation['series'],
                'axis' => 0,
            ];
        }

        if (! array_any($points, static fn (array $point): bool => $point[1] !== null) && $series === []) {
            return new ActivityChart($key, $id, null);
        }

        $hasElevation = $series !== [];
        $gradient = $this->terrainCharts->gradient($context);
        if ($gradient !== null && $gradient['axisType'] === $axisType) {
            $series[] = [
                ...$gradient['series'],
                'axis' => count($axes),
                'auxiliary' => true,
            ];
            $axes[] = [
                ...$gradient['axis'],
                'show' => false,
            ];
        }

        $series[] = [
            'name' => $this->translator->trans('Power'),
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

            $collector = new DataCollector($trackdata, $trackKey, $this->translator, activityView: $context->activityPlotSettings());
            if ($collector->xAxis() !== $axisType) {
                continue;
            }

            $isTime = $trackKey === Trackdata::TIME;
            $series[] = [
                'name' => $isTime ? $this->translator->trans('Time') : $this->translator->trans('Distance'),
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
}
