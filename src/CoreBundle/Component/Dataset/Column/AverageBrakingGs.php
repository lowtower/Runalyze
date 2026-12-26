<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\SummaryMode;

final class AverageBrakingGs extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['avg_braking_gs_left', 'avg_braking_gs_right'];
    }

    public function label(): string
    {
        return $this->translator->trans('Braking Gs');
    }

    public function contentFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->brakingGs();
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
