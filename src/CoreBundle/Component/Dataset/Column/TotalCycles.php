<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

final class TotalCycles extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['total_cycles'];
    }

    public function label(): string
    {
        return 'Total cycles';
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('Cycles');
    }

    public function description(): string
    {
        return $this->translator->trans(
            'Wiederholungen insgesamt.'
        );
    }

    public function contentFor(DatasetContext $context): string
    {
        return (string) $context->activity()
            ->totalCycles();
    }

    public function cssClass(): string
    {
        return 'small';
    }
}
