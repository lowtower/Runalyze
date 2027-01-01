<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\CellTemplate;
use App\Component\Dataset\DatasetContext;

final class Type extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['typeid'];
    }

    public function label(): string
    {
        return $this->translator->trans('Activity type');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('Type');
    }

    public function description(): string
    {
        return $this->translator->trans(
            'The activity type is shown with its abbreviation. '
            . 'It is bold if the type is marked as quality session.'
        );
    }

    public function contentFor(DatasetContext $context): string|CellTemplate
    {
        if ($context->hasType()) {
            $abbreviation = $context->type()->abbreviation;

            return $context->type()->isQualitySession ? new CellTemplate('dataset/column/quality_session.html.twig', [
                'text' => $abbreviation,
            ]) : $abbreviation;
        }

        return '';
    }

    public function isText(): bool
    {
        return true;
    }
}
