<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

final class AirPressure extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['pressure'];
    }

    public function label(): string
    {
        return $this->translator->trans('Air pressure');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('Pressure');
    }

    public function stringFor(DatasetContext $context): string
    {
        $weather = $context->weather();

        if (
            ! $weather->pressure()->isUnknown()
            && (! $context->hasSport() || $context->sport()->isOutside())
        ) {
            return $weather->pressure()->string();
        }

        return '';
    }

    public function cssClass(): string
    {
        return 'small';
    }
}
