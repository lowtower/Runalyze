<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\SummaryMode;

final class Swolf extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['swolf'];
    }

    public function label(): string
    {
        return $this->translator->trans('Swolf');
    }

    public function contentFor(DatasetContext $context): string
    {
        return (string) $context->activity()
            ->swolf();
    }

    public function summaryMode(): SummaryMode
    {
        return SummaryMode::Average;
    }
}
