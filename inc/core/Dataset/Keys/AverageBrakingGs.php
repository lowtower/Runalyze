<?php

declare(strict_types=1);

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Dataset\SummaryMode;

class AverageBrakingGs extends AbstractKey
{
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::AVG_BRAKING_GS;
    }

    public function column(): array
    {
        return ['avg_braking_gs_left', 'avg_braking_gs_right'];
    }

    public function label(): string
    {
        return $this->translator->trans('Braking Gs');
    }

    public function stringFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->brakingGs();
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
