<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Chart\Activity;

use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityPresentationContext;
use Runalyze\Bundle\CoreBundle\Component\Chart\ChartDefinition;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\DistanceUnitSystem;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\HeartRateUnit;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class CompositeChartFactory
{
    private TrackChartData $trackData;

    private TerrainChartFactory $terrainCharts;

    private HeartRateChartFactory $heartRateCharts;

    private PaceChartFactory $paceCharts;

    public function __construct(
        TranslatorInterface $translator,
        ?TrackChartData $trackData = null,
        ?TerrainChartFactory $terrainCharts = null,
        ?HeartRateChartFactory $heartRateCharts = null,
        ?PaceChartFactory $paceCharts = null
    ) {
        $this->trackData = $trackData ?? new TrackChartData($translator);
        $this->terrainCharts = $terrainCharts ?? new TerrainChartFactory($translator);
        $this->heartRateCharts = $heartRateCharts ?? new HeartRateChartFactory($translator);
        $this->paceCharts = $paceCharts ?? new PaceChartFactory($translator);
    }

    public function create(
        ActivityPresentationContext $context,
        DistanceUnitSystem $distanceUnit,
        HeartRateUnit $heartRateUnit,
        ?int $maximumHeartRate,
        ?int $restingHeartRate,
        bool $smooth,
        string $paceAxisMode,
        bool $ignoreOutliers,
        bool $withElevation,
        ?int $minimumPaceSeconds = null,
        ?int $maximumPaceSeconds = null
    ): ActivityChart {
        $key = $withElevation ? 'pacehrelevation' : 'pacehr';
        $activityId = $context->activity()->id();
        $id = $key . '_' . $activityId;
        $groups = [];

        if ($withElevation) {
            $elevation = $this->terrainCharts->elevation($context, $distanceUnit, $smooth);
            if ($elevation !== null) {
                $groups[] = [$elevation['axisType'], $elevation['axis'], [$elevation['series']]];
            }

            $gradient = $this->terrainCharts->gradient($context, $smooth);
            if ($gradient !== null) {
                $groups[] = [$gradient['axisType'], $gradient['axis'], [[
                    ...$gradient['series'],
                    'visible' => false,
                ]]];
            }
        }

        $heartRate = $this->heartRateCharts->heartRate($context, $heartRateUnit, $maximumHeartRate, $restingHeartRate, $smooth);
        $pace = $this->paceCharts->pace($context, $smooth, $paceAxisMode, $ignoreOutliers, $minimumPaceSeconds, $maximumPaceSeconds);
        $heartRateGroup = $heartRate === null ? null : [$heartRate['axisType'], $heartRate['axis'], [$heartRate['series']]];
        $paceGroup = $pace === null ? null : [$pace['axisType'], $pace['axis'], $pace['series']];

        foreach ($withElevation ? [$heartRateGroup, $paceGroup] : [$paceGroup, $heartRateGroup] as $group) {
            if ($group !== null) {
                $groups[] = $group;
            }
        }

        $axisType = null;
        $axes = [];
        $series = [];
        $additionalSeries = [];

        foreach ($groups as [$type, $axis, $items]) {
            $axisType ??= $type;
            if ($type !== $axisType) {
                continue;
            }

            $index = count($axes);
            $axes[] = [
                ...$axis,
                'position' => $index === 0 ? 'left' : 'right',
                'offset' => max(0, $index - 1) * 55,
            ];

            foreach ($items as $itemIndex => $item) {
                $item['axis'] = $index;
                if ($itemIndex === 0) {
                    $series[] = $item;
                } else {
                    $additionalSeries[] = $item;
                }
            }
        }

        if ($axisType === null || $axes === []) {
            return new ActivityChart($key, $id, null);
        }

        return new ActivityChart($key, $id, new ChartDefinition(
            $id,
            600,
            190,
            $this->trackData->xAxis($axisType, $distanceUnit),
            $axes,
            [...$series, ...$additionalSeries],
            selection: true,
            route: $this->trackData->route($activityId, $axisType, $this->trackData->routeDistance($context))
        ));
    }
}
