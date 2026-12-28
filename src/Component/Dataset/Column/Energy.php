<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\SummaryMode;

final class Energy extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['kcal'];
    }

    public function label(): string
    {
        return $this->translator->trans('Energy');
    }

    public function description(): string
    {
        return $this->translator->trans('Energy values are taken from your device or calculated by a simple formula.');
    }

    public function contentFor(DatasetContext $context): string
    {
        if ($context->activity()->energy() > 0) {
            return $context->dataview()
                ->energy()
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
