<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\CellTemplate;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

final class PercentageHilly extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['percentage_hilly'];
    }

    public function label(): string
    {
        return $this->translator->trans('Percentage hilly');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('Hilly');
    }

    public function contentFor(DatasetContext $context): string|CellTemplate
    {
        if (! $context->activity()->isPublic() && $context->isShared() || $context->activity()->id() <= 0) {
            return $context->dataview()
                ->percentageHilly();
        }

        return CellTemplate::windowLink('activity/' . $context->activity()->id() . '/climb-score', $context->dataview()->percentageHilly());
    }
}
