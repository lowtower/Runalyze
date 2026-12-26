<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

final class WindChill extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['temperature', 'wind_speed', 'distance', 's'];
    }

    public function label(): string
    {
        return $this->translator->trans('Windchill');
    }

    public function description(): string
    {
        return $this->translator->trans(
            'Windchill is the perceived air temperature felt by the body on exposed skin due to the flow of air.'
        );
    }

    public function stringFor(DatasetContext $context): string
    {
        $weather = $context->weather();

        if (
            ! $weather->temperature()->isEmpty()
            && ! $weather->windSpeed()->isUnknown()
            && (! $context->hasSport() || $context->sport()->isOutside())
        ) {
            return $context->dataview()
                ->windChillFactor()
                ->string();
        }

        return '';
    }

    public function cssClass(): string
    {
        return 'small';
    }
}
