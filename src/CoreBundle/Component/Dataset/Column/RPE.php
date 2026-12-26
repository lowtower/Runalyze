<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Twig\Markup;

final class RPE extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['rpe'];
    }

    public function label(): string
    {
        return $this->translator->trans('RPE');
    }

    public function description(): string
    {
        return $this->translator->trans('Rating of Perceived Exertion or Borg scale, a scale devised to show perceived exertion during exercise');
    }

    public function contentFor(DatasetContext $context): Markup
    {
        return new Markup((string) $context->dataview()->rpe(), 'UTF-8');
    }
}
