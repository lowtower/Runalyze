<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\SummaryMode;

final class VerticalOscillation extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['vertical_oscillation'];
    }

    public function label(): string
    {
        return $this->translator->trans('Vertical oscillation');
    }

    public function description(): string
    {
        return $this->translator->trans('Vertical oscillation is your vertical motion of your torso measured in centimeters');
    }

    public function contentFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->verticalOscillation();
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
