<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

final class HeatIndex extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['temperature', 'humidity'];
    }

    public function label(): string
    {
        return $this->translator->trans('Heat index');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('HI');
    }

    public function description(): string
    {
        return $this->translator->trans(
            'The heat index is a measure of how hot it really feels when relative humidity is factored with the actual air temperature.'
        );
    }

    public function stringFor(DatasetContext $context): string
    {
        $weather = $context->weather();

        if (
            ! $weather->temperature()->isEmpty()
            && ! $weather->humidity()->isUnknown()
            && (! $context->hasSport() || $context->sport()->isOutside())
        ) {
            return $context->dataview()
                ->heatIndex()
                ->getIcon();
        }

        return '';
    }

    public function cssClass(): string
    {
        return 'small';
    }
}
