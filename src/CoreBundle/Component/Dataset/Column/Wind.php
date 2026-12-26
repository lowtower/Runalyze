<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WindIcon;
use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Twig\Markup;

final class Wind extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['wind_speed', 'wind_deg'];
    }

    public function label(): string
    {
        return $this->translator->trans('Wind');
    }

    public function contentFor(DatasetContext $context): string|Markup
    {
        $weather = $context->weather();

        if (
            (! $weather->windSpeed()->isUnknown() || ! $weather->windDegree()->isUnknown())
            && (! $context->hasSport() || $context->sport()->isOutside)
        ) {
            return new Markup(new WindIcon($weather->windSpeed(), $weather->windDegree(), $this->translator)->code(), 'UTF-8');
        }

        return '';
    }
}
