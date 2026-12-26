<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\SummaryMode;

final class HeartrateMaximum extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['pulse_max'];
    }

    public function label(): string
    {
        return $this->translator->trans('max.') . ' ' . $this->translator->trans('Heart rate');
    }

    public function shortLabel(): string
    {
        return 'max. ' . $this->translator->trans('HR');
    }

    public function contentFor(DatasetContext $context): string
    {
        if ($context->activity()->hrMax() > 0) {
            return $context->dataview()
                ->hrMax()
                ->string();
        }

        return '';
    }

    public function summaryMode(): SummaryMode
    {
        return SummaryMode::Maximum;
    }

    public function cssClass(): string
    {
        return 'small';
    }

    public function valueDependendCssStyle(DatasetContext $context): ?array
    {
        return HeartrateAverage::hrBarCssStyle($context->dataview()->hrMax(), 'bar red');
    }
}
