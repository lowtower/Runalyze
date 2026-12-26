<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\SummaryMode;

final class HeartrateAverageActive extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['pulse_avg_active'];
    }

    public function label(): string
    {
        return '&#216; ' . $this->translator->trans('Heart rate') . ' active rounds';
    }

    public function shortLabel(): string
    {
        return '&#216;  ' . $this->translator->trans('HR') . ' act';
    }

    public function stringFor(DatasetContext $context): string
    {
        if ($context->activity()->hrAvgActive() > 0) {
            return $context->dataview()
                ->hrAvgActive()
                ->string();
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

    public function valueDependendCssStyle(DatasetContext $context): ?array
    {
        return HeartrateAverage::hrBarCssStyle($context->dataview()->hrAvgActive());
    }
}
