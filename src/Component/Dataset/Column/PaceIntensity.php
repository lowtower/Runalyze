<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Activity\Data\ActivityDetails;
use App\Component\Activity\PaceFormatter;
use App\Component\Activity\Tool\PaceZoneLabels;
use App\Component\Activity\Tool\PaceZones;
use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\CellTemplate;
use App\Component\Dataset\DatasetContext;
use App\Component\Unit\PaceUnit;

final class PaceIntensity extends AbstractDatasetColumn
{
    private const array EXAMPLE_ZONES = [[
        'pace' => 240,
    ], [
        'pace' => 270,
    ], [
        'pace' => 300,
    ], [
        'pace' => 330,
    ], [
        'pace' => 390,
    ]];

    public function fields(): array
    {
        return [ActivityDetails::DISTANCE];
    }

    public function label(): string
    {
        return $this->translator->trans('Intensity') . ' (' . $this->translator->trans('Pace') . ')';
    }

    public function description(): string
    {
        return $this->translator->trans('You can create your own pace zones in the settings of the sport.');
    }

    public function contentFor(DatasetContext $context): string|CellTemplate
    {
        $activityId = (int) $context->activity()->id();
        if ($activityId <= 0 || $context->activity()->distance() <= 0 || ! $context->hasSport() || $context->sport()->paceZones === []) {
            return '';
        }

        return $this->bar($context->metadata()->paceHistogram($activityId), new PaceZones($context->sport()->paceZones), $context->sport()->paceUnit);
    }

    public function exampleFor(DatasetContext $context): string|CellTemplate
    {
        return $this->bar([
            235 => 300,
            290 => 900,
            320 => 1500,
            360 => 900,
        ], new PaceZones(self::EXAMPLE_ZONES), PaceUnit::SecondsPerKilometer);
    }

    /**
     * @param array<int, float|int> $histogram seconds by pace [s/km]
     */
    private function bar(array $histogram, PaceZones $paceZones, PaceUnit $paceUnit): string|CellTemplate
    {
        $labels = new PaceZoneLabels($paceZones, new PaceFormatter($paceUnit), $this->translator);
        $zones = $paceZones->shares($histogram);

        return $zones === [] ? '' : new CellTemplate('dataset/column/intensity.html.twig', [
            'zones' => array_map(static fn (array $zone): array => [
                'label' => $labels->label($zone['index']),
                'color' => $zone['color'],
                'percentage' => $zone['percentage'],
            ], $zones),
        ]);
    }
}
