<?php

declare(strict_types=1);

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

class PercentageHilly extends AbstractKey
{
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::PERCENTAGE_HILLY;
    }

    public function column(): string
    {
        return 'percentage_hilly';
    }

    public function label(): string
    {
        return $this->translator->trans('Percentage hilly');
    }

    public function shortLabel(): string
    {
        return $this->translator->trans('Hilly');
    }

    public function description(): string
    {
        return $this->translator->trans(
            '' // TODO
        );
    }

    public function stringFor(DatasetContext $context): string
    {
        if (! $context->activity()->isPublic() && $context->isShared() || $context->activity()->id() <= 0) {
            return $context->dataview()
                ->percentageHilly();
        }

        return '<a class="window" href="activity/' . $context->activity()->id() . '/climb-score">' . $context->dataview()->percentageHilly() . '</a>';
    }
}
