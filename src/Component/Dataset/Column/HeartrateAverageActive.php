<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\SummaryMode;

final class HeartrateAverageActive extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['pulse_avg_active'];
    }

    public function label(): string
    {
        return 'Ø ' . $this->translator->trans('Heart rate') . ' active rounds';
    }

    public function shortLabel(): string
    {
        return 'Ø ' . $this->translator->trans('HR') . ' act';
    }

    public function contentFor(DatasetContext $context): string
    {
        if ($context->activity()->hrAvgActive() > 0) {
            return $context->dataview()
                ->hrAvgActive()
                ->string();
        }

        return '';
    }

    public function summaryMode(): SummaryMode
    {
        return SummaryMode::Average;
    }

    public function cssClass(): string
    {
        return 'small';
    }

    public function valueDependendCssStyle(DatasetContext $context): ?array
    {
        return HeartrateAverage::hrBarCssStyle($context->dataview()->hrAvgActive());
    }
}
