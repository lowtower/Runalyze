<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\CellTemplate;
use App\Component\Dataset\DatasetContext;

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
            'The climb score rates the climbs of the activity from 0.0 to 10.0.'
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
