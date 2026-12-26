<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\SummaryMode;

final class ElapsedTime extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['elapsed_time'];
    }

    public function label(): string
    {
        return $this->translator->trans('Elapsed time');
    }

    public function description(): string
    {
        return $this->translator->trans('Elapsed time is the difference between end and start of your activity including pauses.');
    }

    public function contentFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->elapsedTime();
    }

    public function summaryMode(): SummaryMode
    {
        return SummaryMode::Sum;
    }
}
