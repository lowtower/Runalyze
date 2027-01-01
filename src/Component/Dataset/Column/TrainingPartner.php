<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\CellTemplate;
use App\Component\Dataset\DatasetContext;

final class TrainingPartner extends AbstractDatasetColumn
{
    private const int DEFAULT_CUT = 20;

    public function fields(): array
    {
        return ['partner'];
    }

    public function label(): string
    {
        return $this->translator->trans('Training partner');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('Partner');
    }

    public function description(): string
    {
        return sprintf(
            $this->translator->trans('Training partner are automatically cut after %u characters.'),
            self::DEFAULT_CUT
        );
    }

    public function contentFor(DatasetContext $context): string|CellTemplate
    {
        return CellTemplate::shortened(
            implode(', ', $context->activity()->partners()),
            self::DEFAULT_CUT
        );
    }

    public function cssClass(): string
    {
        return 'small l';
    }

    public function isText(): bool
    {
        return true;
    }
}
