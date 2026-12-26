<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\SummaryMode;
use Twig\Markup;

final class Trimp extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['trimp'];
    }

    public function label(): string
    {
        return $this->translator->trans('TRIMP');
    }

    public function description(): string
    {
        return $this->translator->trans(
            'Trimp values are colored based on their value, '
            . 'slightly transparent for low values and dark red for high values.'
        );
    }

    public function contentFor(DatasetContext $context): Markup
    {
        return new Markup($context->dataview()->trimp(), 'UTF-8');
    }

    public function summaryMode(): SummaryMode
    {
        return SummaryMode::Sum;
    }
}
