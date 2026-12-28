<?php

declare(strict_types=1);

namespace App\Component\Dataset\Column;

use App\Component\Dataset\AbstractDatasetColumn;
use App\Component\Dataset\DatasetContext;
use Twig\Markup;

final class FitTrainingEffectBenefit extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['fit_training_effect_benefit'];
    }

    public function label(): string
    {
        return $this->translator->trans('Training effect benefit');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('TEB');
    }

    public function description(): string
    {
        return $this->translator->trans(
            'Benefit of the activity for the training.'
        );
    }

    public function contentFor(DatasetContext $context): Markup
    {
        return new Markup($context->dataview()->fitTrainingEffectBenefit(), 'UTF-8');
    }

    public function cssClass(): string
    {
        return 'small';
    }
}
