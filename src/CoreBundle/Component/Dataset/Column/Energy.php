<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\SummaryMode;

final class Energy extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['kcal'];
    }

    public function label(): string
    {
        return $this->translator->trans('Energy');
    }

    public function description(): string
    {
        return $this->translator->trans('Energy values are taken from your device or calculated by a simple formula.');
    }

    public function contentFor(DatasetContext $context): string
    {
        if ($context->activity()->energy() > 0) {
            return $context->dataview()
                ->energy()
                ->string();
        }

        return '';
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
