<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\SummaryMode;

final class Duration extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['s'];
    }

    public function label(): string
    {
        return $this->translator->trans('Duration');
    }

    public function contentFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->duration()
            ->string();
    }

    public function summaryMode(): SummaryMode
    {
        return SummaryMode::Sum;
    }
}
