<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\CellTemplate;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\SummaryMode;

final class Elevation extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['elevation'];
    }

    public function label(): string
    {
        return $this->translator->trans('Elevation');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('Elev.');
    }

    public function description(): string
    {
        return $this->translator->trans('Calculated value for total elevation, i.e. maximum of total ascent or descent.');
    }

    public function contentFor(DatasetContext $context): string|CellTemplate
    {
        if ($context->activity()->elevation() > 0) {
            if ($context->activity()->id() > 0 && ! $context->isShared()) {
                return CellTemplate::windowLink('activity/' . $context->activity()->id() . '/elevation-info', $context->dataview()->elevation()->string());
            }

            return $context->dataview()
                ->elevation()
                ->string();
        }

        return '';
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
