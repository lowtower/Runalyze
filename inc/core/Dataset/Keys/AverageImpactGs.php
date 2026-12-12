<?php

declare(strict_types=1);

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Dataset\SummaryMode;

class AverageImpactGs extends AbstractKey
{
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::AVG_IMPACT_GS;
    }

    public function column(): array
    {
        return ['avg_impact_gs_left', 'avg_impact_gs_right'];
    }

    public function label(): string
    {
        return $this->translator->trans('Impact Gs');
    }

    public function stringFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->impactGs();
    }

    public function summaryMode(): int
    {
        return SummaryMode::AVG;
    }

    public function cssClass(): string
    {
        return 'small';
    }
}
