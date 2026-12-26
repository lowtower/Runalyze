<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\SummaryMode;

final class AverageBrakingGs extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['avg_braking_gs_left', 'avg_braking_gs_right'];
    }

    public function label(): string
    {
        return $this->translator->trans('Braking Gs');
    }

    public function contentFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->brakingGs();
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
