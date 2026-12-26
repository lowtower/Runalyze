<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

final class Gradient extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['elevation', 'distance'];
    }

    public function label(): string
    {
        return $this->translator->trans('Gradient');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('Grad.');
    }

    public function description(): string
    {
        return $this->translator->trans('The gradient describes the ratio of elevation gain (or less) and distance. Dividing total elevation by total distance gives this value.');
    }

    public function contentFor(DatasetContext $context): string
    {
        if ($context->activity()->elevation() > 0 && $context->activity()->distance() > 0) {
            return $context->dataview()
                ->gradientInPercent();
        }

        return '';
    }

    public function cssClass(): string
    {
        return 'small';
    }
}
