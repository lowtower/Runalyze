<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\DatasetContext;
use App\Component\Dataset\SummaryMode;

final class AveragePronationExcursion extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['avg_pronation_excursion_left', 'avg_pronation_excursion_right'];
    }

    public function label(): string
    {
        return $this->translator->trans('Pronation excursion');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('Pronation');
    }

    public function contentFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->pronationExcursion();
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
