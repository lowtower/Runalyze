<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\SummaryMode;

final class HeartrateMaximum extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['pulse_max'];
    }

    public function label(): string
    {
        return $this->translator->trans('max.') . ' ' . $this->translator->trans('Heart rate');
    }

    public function shortLabel(): string
    {
        return 'max. ' . $this->translator->trans('HR');
    }

    public function contentFor(DatasetContext $context): string
    {
        if ($context->activity()->hrMax() > 0) {
            return $context->dataview()
                ->hrMax()
                ->string();
        }

        return '';
    }

    public function summaryMode(): SummaryMode
    {
        return SummaryMode::Maximum;
    }

    public function cssClass(): string
    {
        return 'small';
    }

    public function valueDependendCssStyle(DatasetContext $context): ?array
    {
        return HeartrateAverage::hrBarCssStyle($context->dataview()->hrMax(), 'bar red');
    }
}
