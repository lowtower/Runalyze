<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\SummaryMode;

final class Duration extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['s'];
    }

    public function label(): string
    {
        return $this->translator->trans('Duration');
    }

    public function contentFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->duration()
            ->string();
    }

    public function summaryMode(): SummaryMode
    {
        return SummaryMode::Sum;
    }
}
