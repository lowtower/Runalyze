<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\SummaryMode;

final class VerticalOscillation extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['vertical_oscillation'];
    }

    public function label(): string
    {
        return $this->translator->trans('Vertical oscillation');
    }

    public function description(): string
    {
        return $this->translator->trans('Vertical oscillation is your vertical motion of your torso measured in centimeters');
    }

    public function contentFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->verticalOscillation();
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
