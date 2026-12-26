<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

final class FitRecoveryTime extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['fit_recovery_time'];
    }

    public function label(): string
    {
        return $this->translator->trans('Recovery time') . ' ' . $this->translator->trans('(by file)');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('Recovery time');
    }

    public function description(): string
    {
        return $this->translator->trans(
            'Garmin calculates a suggested recovery time based on your '
            . 'heart rate variability right after the end of your activity.'
        );
    }

    public function contentFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->fitRecoveryTime();
    }

    public function cssClass(): string
    {
        return 'small';
    }
}
