<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\SummaryMode;

final class Cadence extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['cadence'];
    }

    public function label(): string
    {
        return $this->translator->trans('Cadence');
    }

    public function contentFor(DatasetContext $context): string
    {
        if ($context->activity()->cadence() > 0) {
            return $context->dataview()
                ->cadence()
                ->asString();
        }

        return '';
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
