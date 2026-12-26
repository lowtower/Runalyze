<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\SummaryMode;

final class StrideLength extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['stride_length'];
    }

    public function label(): string
    {
        return $this->translator->trans('Stride length');
    }

    public function contentFor(DatasetContext $context): string
    {
        if ($context->activity()->strideLength() > 0) {
            return $context->dataview()
                ->strideLength()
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
}
