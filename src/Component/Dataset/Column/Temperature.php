<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\SummaryMode;

final class Temperature extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['temperature'];
    }

    public function label(): string
    {
        return $this->translator->trans('Temperature');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('Temp.');
    }

    public function contentFor(DatasetContext $context): string
    {
        // #TSC show the temperatur in the dataset if temp is available; the original code only shows in case of "not indoor"
        if (! $context->weather()->temperature()->isEmpty()) {
            return $context->dataview()->temperature()->string();
        }

        return '';
    }

    public function summaryMode(): SummaryMode
    {
        return SummaryMode::AverageWithZero;
    }

    public function cssClass(): string
    {
        return 'small';
    }

    public function defaultCssStyle(): string
    {
        return 'width:35px;';
    }
}
