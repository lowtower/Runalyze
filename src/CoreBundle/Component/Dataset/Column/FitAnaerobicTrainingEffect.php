<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

final class FitAnaerobicTrainingEffect extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['fit_anaerobic_training_effect'];
    }

    public function label(): string
    {
        // #TSC: label on the dataview-configuration screen
        return $this->translator->trans('Anaerob Training Effect') . ' ' . $this->translator->trans('(by file)');
    }

    public function shortLabel(): string
    {
        // #TSC: short-label for main-table
        return $this->translator->trans('ATE');
    }

    public function description(): string
    {
        return $this->translator->trans(
            'Anaerobic Training Effect is an indicator between 0.0 (none) and 5.0 (overreaching) '
            . 'to rate the impact of anaerobic exercise on your body.'
        );
    }

    public function contentFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->fitAnaerobicTrainingEffect();
    }

    public function cssClass(): string
    {
        return 'small';
    }
}
