<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\DatasetContext;

final class AverageRespirationRate extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['avg_respiration_rate'];
    }

    public function label(): string
    {
        return $this->translator->trans('Avg respiration rate') . ' ' . $this->translator->trans('(by file)');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('Avg respiration rate');
    }

    public function description(): string
    {
        return $this->translator->trans(
            'The respiration rate is the number of breaths per minute (brpm). '
            . 'One breath consists of breathing in and breathing out.'
        );
    }

    public function contentFor(DatasetContext $context): string
    {
        return (string) $context->activity()
            ->avgRespirationRate();
    }

    public function cssClass(): string
    {
        return 'small';
    }
}
