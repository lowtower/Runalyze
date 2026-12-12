<?php

declare(strict_types=1);

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Dataset\SummaryMode;

class AverageFootstrikeType extends AbstractKey
{
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::AVG_FOOTSTRIKE_TYPE;
    }

    public function column(): array
    {
        return ['avg_footstrike_type_left', 'avg_footstrike_type_right'];
    }

    public function label(): string
    {
        return $this->translator->trans('Footstrike type');
    }

    public function stringFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->footstrikeType();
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
