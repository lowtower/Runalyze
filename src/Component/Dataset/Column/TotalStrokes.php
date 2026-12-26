<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\SummaryMode;

final class TotalStrokes extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['total_strokes'];
    }

    public function label(): string
    {
        return $this->translator->trans('Total strokes');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('Strokes');
    }

    public function contentFor(DatasetContext $context): string
    {
        return (string) $context->activity()
            ->totalStrokes();
    }

    public function summaryMode(): SummaryMode
    {
        return SummaryMode::Sum;
    }

    public function cssClass(): string
    {
        return 'small';
    }
}
