<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\DatasetContext;

final class FitLoadPeak extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['fit_load_peak'];
    }

    public function label(): string
    {
        return $this->translator->trans('Training load peak');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('Load');
    }

    public function description(): string
    {
        return $this->translator->trans(
            'Die Belastung eines Trainings ist ein numerischer Wert, der angibt, inwieweit sich das Training auf den Körper auswirkt.'
        );
    }

    public function contentFor(DatasetContext $context): string
    {
        return (string) $context->activity()
            ->fitLoadPeak();
    }

    public function cssClass(): string
    {
        return 'small';
    }
}
