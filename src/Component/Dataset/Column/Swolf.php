<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\SummaryMode;

final class Swolf extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['swolf'];
    }

    public function label(): string
    {
        return $this->translator->trans('Swolf');
    }

    public function fullLabel(): string
    {
        return $this->translator->trans('Strokes plus seconds per pool length');
    }

    public function contentFor(DatasetContext $context): string
    {
        return (string) $context->activity()
            ->swolf();
    }

    public function summaryMode(): SummaryMode
    {
        return SummaryMode::Average;
    }
}
