<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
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
            'Nutzen der Aktivität für das Training.'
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
