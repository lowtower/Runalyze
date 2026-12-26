<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

final class FitTrainingEffect extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['fit_training_effect'];
    }

    public function label(): string
    {
        // #TSC: Add aerobic
        return $this->translator->trans('(Aerob) Training Effect') . ' ' . $this->translator->trans('(by file)');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('TE');
    }

    public function description(): string
    {
        return $this->translator->trans(
            '(Aerob) Training Effect is an indicator between 0.0 (none) and 5.0 (overreaching) '
            . 'to rate the impact of aerobic exercise on your body.'
        );
    }

    public function contentFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->fitTrainingEffect();
    }

    public function cssClass(): string
    {
        return 'small';
    }
}
