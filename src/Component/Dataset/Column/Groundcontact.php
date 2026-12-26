<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\SummaryMode;

final class Groundcontact extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['groundcontact'];
    }

    public function label(): string
    {
        return $this->translator->trans('Ground contact time');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('Groundcontact');
    }

    public function contentFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->groundcontact();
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
