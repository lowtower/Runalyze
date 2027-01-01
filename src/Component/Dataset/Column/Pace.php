<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Activity\PaceFormatter;
use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\SummaryMode;
use App\Component\Unit\PaceUnit;

final class Pace extends AbstractDatasetColumn
{
    public const string DURATION_SUM_WITH_DISTANCE_KEY = 's_sum_with_distance';

    public function label(): string
    {
        return $this->translator->trans('Pace');
    }

    public function contentFor(DatasetContext $context): string
    {
        $pace = $this->secondsPerKilometer($context);
        if ($pace === null) {
            return '';
        }

        $unit = $context->hasSport() ? $context->sport()->paceUnit : PaceUnit::KilometerPerHour;

        return new PaceFormatter($unit)->format($pace);
    }

    public function summaryMode(): SummaryMode
    {
        return SummaryMode::Average;
    }

    private function secondsPerKilometer(DatasetContext $context): ?int
    {
        $activity = $context->activity();
        $distance = $activity->distance();
        if ($distance === null || $distance <= 0) {
            return null;
        }

        $durationWithDistance = $context->data(self::DURATION_SUM_WITH_DISTANCE_KEY, true);
        if ($durationWithDistance !== null && $durationWithDistance <= 0) {
            return null;
        }

        return PaceFormatter::secondsPerKilometer((float) ($durationWithDistance ?? $activity->duration()), $distance);
    }
}
