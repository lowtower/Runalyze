<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\CellTemplate;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

final class WithGoal extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['with_goal'];
    }

    public function label(): string
    {
        return $this->translator->trans('Training with goal');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('TG');
    }

    public function description(): string
    {
        return $this->translator->trans(
            'This training has a goal like Garmins Pace-Goal or Garmins (custom-) targets.'
        );
    }

    public function contentFor(DatasetContext $context): string|CellTemplate
    {
        if ($context->activity()->withGoal()) {
            return CellTemplate::icon('fa-flag-checkered');
        }

        return '';
    }

    public function cssClass(): string
    {
        return 'small';
    }
}
