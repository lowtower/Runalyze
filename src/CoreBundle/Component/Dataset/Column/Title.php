<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\CellTemplate;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

final class Title extends AbstractDatasetColumn
{
    private const int DEFAULT_CUT = 20;

    public function fields(): array
    {
        return ['title'];
    }

    public function label(): string
    {
        return $this->translator->trans('Title');
    }

    public function description(): string
    {
        return sprintf(
            $this->translator->trans('Titles are automatically cut after %u characters.'),
            self::DEFAULT_CUT
        );
    }

    public function contentFor(DatasetContext $context): string|CellTemplate
    {
        return CellTemplate::shortened(
            $context->activity()
                ->title(),
            self::DEFAULT_CUT
        );
    }

    public function cssClass(): string
    {
        return 'small l';
    }
}
