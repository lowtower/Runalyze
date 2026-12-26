<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\SummaryMode;

final class TotalStrokes extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['total_strokes'];
    }

    public function label(): string
    {
        return $this->translator->trans('Total strokes');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('Strokes');
    }

    public function contentFor(DatasetContext $context): string
    {
        return (string) $context->activity()
            ->totalStrokes();
    }

    public function summaryMode(): SummaryMode
    {
        return SummaryMode::Sum;
    }

    public function cssClass(): string
    {
        return 'small';
    }
}
