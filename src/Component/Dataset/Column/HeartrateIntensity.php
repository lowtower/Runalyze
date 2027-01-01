<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Activity\Data\ActivityDetails;
use App\Component\Activity\Tool\HeartRateZones;
use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\CellTemplate;
use App\Component\Dataset\DatasetContext;

final class HeartrateIntensity extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return [ActivityDetails::MAX_HR_USER, ActivityDetails::HR_ZONE_BOUNDS];
    }

    public function label(): string
    {
        return $this->translator->trans('Intensity') . ' (' . $this->translator->trans('Heart rate') . ')';
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('Intensity');
    }

    public function description(): string
    {
        return $this->translator->trans('Heart rate zones');
    }

    public function contentFor(DatasetContext $context): string|CellTemplate
    {
        $activityId = (int) $context->activity()->id();
        $maximalHeartRate = $context->maximalHeartRate();
        if ($activityId <= 0 || $maximalHeartRate <= 0) {
            return '';
        }

        return $this->bar($context->metadata()->heartRateHistogram($activityId), $maximalHeartRate, $context);
    }

    public function exampleFor(DatasetContext $context): string|CellTemplate
    {
        return $this->bar([
            110 => 900,
            130 => 1500,
            150 => 800,
            170 => 400,
        ], 190, $context);
    }

    /**
     * @param array<int, float|int> $histogram seconds by heart rate [bpm]
     */
    private function bar(array $histogram, int $maximalHeartRate, DatasetContext $context): string|CellTemplate
    {
        $sportBounds = $context->hasSport() ? $context->sport()->hrZoneBounds : null;
        $zones = new HeartRateZones($context->activity()->hrZoneBounds(), $sportBounds, $maximalHeartRate)->shares($histogram);

        return $zones === [] ? '' : new CellTemplate('dataset/column/intensity.html.twig', [
            'zones' => array_map(static fn (array $zone): array => [
                'label' => ($zone['text'] === '' ? '' : $zone['text'] . ', ') . $zone['start'] . '–' . $zone['end'] . ' bpm',
                'color' => $zone['color'],
                'percentage' => $zone['percentage'],
            ], $zones),
        ]);
    }
}
