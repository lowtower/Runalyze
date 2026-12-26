<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

final class AverageRespirationRate extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['avg_respiration_rate'];
    }

    public function label(): string
    {
        return $this->translator->trans('Avg respiration rate') . ' ' . $this->translator->trans('(by file)');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('Avg respiration rate');
    }

    public function description(): string
    {
        return $this->translator->trans(
            'Die Atemfrequenz ist ein Messwert für die Anzahl der Atemzüge pro Minute (brpm) während des Tages. '
            . 'Ein Atemzug umfasst sowohl das Einatmen als auch das Ausatmen.'
        );
    }

    public function contentFor(DatasetContext $context): string
    {
        return (string) $context->activity()
            ->avgRespirationRate();
    }

    public function cssClass(): string
    {
        return 'small';
    }
}
