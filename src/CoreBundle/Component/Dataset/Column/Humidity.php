<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

final class Humidity extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['humidity'];
    }

    public function label(): string
    {
        return $this->translator->trans('Humidity');
    }

    public function stringFor(DatasetContext $context): string
    {
        $weather = $context->weather();

        if (
            ! $weather->humidity()->isUnknown()
            && (! $context->hasSport() || $context->sport()->isOutside())
        ) {
            return $weather->humidity()->string();
        }

        return '';
    }

    public function cssClass(): string
    {
        return 'small';
    }
}
