<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\DatasetContext;
use Twig\Markup;

final class Sport extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['sportid'];
    }

    public function label(): string
    {
        return $this->translator->trans('Sport');
    }

    public function shortLabel(): string
    {
        return '';
    }

    public function description(): string
    {
        return $this->translator->trans('The sports icon is shown.');
    }

    public function contentFor(DatasetContext $context): string|Markup
    {
        if ($context->hasSport()) {
            return new Markup($context->sport()->icon(), 'UTF-8');
        }

        return '';
    }
}
