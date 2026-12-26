<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

final class Daytime extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['time'];
    }

    public function label(): string
    {
        return $this->translator->trans('Daytime');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('Time');
    }

    public function isPublicByDefault(): bool
    {
        return false;
    }

    public function description(): string
    {
        return $this->translator->trans('Exact daytime of the activity. (the date itself is always shown)');
    }

    public function contentFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->daytime();
    }

    public function cssClass(): string
    {
        return 'c';
    }
}
