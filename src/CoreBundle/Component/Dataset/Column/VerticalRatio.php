<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\SummaryMode;

final class VerticalRatio extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['vertical_ratio'];
    }

    public function label(): string
    {
        return $this->translator->trans('Vertical ratio');
    }

    public function description(): string
    {
        return $this->translator->trans('Vertical ratio is the ratio of vertical oscillation to stride length.');
    }

    public function contentFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->verticalRatio();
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
