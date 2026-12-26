<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\SummaryMode;

final class Power extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['power'];
    }

    public function label(): string
    {
        return $this->translator->trans('Power');
    }

    public function contentFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->power();
    }

    public function summaryMode(): SummaryMode
    {
        return SummaryMode::Average;
    }

    public function cssClass(): string
    {
        return 'small';
    }
}
