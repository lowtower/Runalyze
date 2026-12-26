<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\CellTemplate;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

final class ClimbScore extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['climb_score'];
    }

    public function label(): string
    {
        return $this->translator->trans('Climb Score');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('CS');
    }

    public function description(): string
    {
        return $this->translator->trans(
            '' // TODO
        );
    }

    public function contentFor(DatasetContext $context): string|CellTemplate
    {
        if (! $context->activity()->isPublic() && $context->isShared() || $context->activity()->id() <= 0) {
            return $context->dataview()
                ->climbScore();
        }

        return CellTemplate::windowLink('activity/' . $context->activity()->id() . '/climb-score', $context->dataview()->climbScore());
    }
}
