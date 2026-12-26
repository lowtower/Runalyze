<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\SummaryMode;

final class GroundcontactBalance extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['groundcontact_balance'];
    }

    public function label(): string
    {
        return $this->translator->trans('Ground contact balance');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('GCB');
    }

    public function description(): string
    {
        return $this->translator->trans('Ground contact time balance measures your running symmetry.');
    }

    public function contentFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->groundcontactBalance();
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
