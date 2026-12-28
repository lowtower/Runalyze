<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\SummaryMode;

final class AverageFootstrikeType extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['avg_footstrike_type_left', 'avg_footstrike_type_right'];
    }

    public function label(): string
    {
        return $this->translator->trans('Footstrike type');
    }

    public function contentFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->footstrikeType();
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
