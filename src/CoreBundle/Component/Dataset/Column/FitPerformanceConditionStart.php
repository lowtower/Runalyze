<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

final class FitPerformanceConditionStart extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['fit_performance_condition'];
    }

    public function label(): string
    {
        return $this->translator->trans('Performance Condition') . ' ' . $this->translator->trans('at start') . ' ' . $this->translator->trans('(by file)');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('PC start');
    }

    public function description(): string
    {
        return $this->translator->trans(
            'The performance condition is an assessment, detected by some Garmin devices, '
            . 'of your ability to perform compared to your average fitness level.'
        );
    }

    public function contentFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->fitPerformanceConditionStart();
    }

    public function cssClass(): string
    {
        return 'small';
    }
}
