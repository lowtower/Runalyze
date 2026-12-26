<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\SummaryMode;

final class Groundcontact extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['groundcontact'];
    }

    public function label(): string
    {
        return $this->translator->trans('Ground contact time');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('Groundcontact');
    }

    public function contentFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->groundcontact();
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
