<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

final class FlightRatio extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['cadence', 'groundcontact'];
    }

    public function label(): string
    {
        return $this->translator->trans('Flight ratio');
    }

    public function contentFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->flightRatio();
    }

    public function cssClass(): string
    {
        return 'small';
    }
}
