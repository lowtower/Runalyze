<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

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

    public function stringFor(DatasetContext $context): string
    {
        if ($context->hasType()) {
            $abbreviation = htmlspecialchars($context->type()->abbreviation());

            return $context->type()
                ->isQualitySession() ? '<strong>' . $abbreviation . '</strong>' : $abbreviation;
        }

        return '';
    }
}
