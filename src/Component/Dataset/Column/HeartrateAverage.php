<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\SummaryMode;

final class HeartrateAverage extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['pulse_avg'];
    }

    public function label(): string
    {
        return $this->translator->trans('avg.') . ' ' . $this->translator->trans('Heart rate');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('avg.') . ' ' . $this->translator->trans('HR');
    }

    public function contentFor(DatasetContext $context): string
    {
        if ($context->activity()->hrAvg() > 0) {
            return $context->dataview()
                ->hrAvg()
                ->string();
        }

        return '';
    }

    public function summaryMode(): SummaryMode
    {
        return SummaryMode::Average;
    }
}
