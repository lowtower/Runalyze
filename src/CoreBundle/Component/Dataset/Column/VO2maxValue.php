<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Dataset\Column;

use Runalyze\Bundle\CoreBundle\Component\Dataset\AbstractDatasetColumn;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Dataset\SummaryMode;

final class VO2maxValue extends AbstractDatasetColumn
{
    public function fields(): array
    {
        return ['vo2max', 'vo2max_with_elevation'];
    }

    public function label(): string
    {
        return $this->translator->trans('Effective VO<sub>2</sub>max');
    }

    public function shortLabel(): string
    {
        return 'VO<sub>2</sub>max';
    }

    public function description(): string
    {
        return $this->translator->trans(
            'Estimated VO<sub>2</sub>max based on pace and heart rate. '
            . 'The value is slightly transparent if it is not used for your VO<sub>2</sub>max shape.'
        );
    }

    public function stringFor(DatasetContext $context): string
    {
        if ($context->isRunning() && $context->dataview()->usedVO2maxValue() > 0) {
            if (! $context->isShared() && $context->activity()->id() > 0) {
                if (! $context->activity()->usesVO2max()) {
                    return '<a class="window unimportant" href="activity/' . $context->activity()->id() . '/vo2max-info">' . $context->dataview()->vo2max() . '</a>';
                }

                return '<a class="window" href="activity/' . $context->activity()->id() . '/vo2max-info">' . $context->dataview()->vo2max() . '</a>';
            }

            return $context->dataview()
                ->vo2max();
        }

        return '';
    }

    public function summaryMode(): SummaryMode
    {
        return SummaryMode::VO2max;
    }
}
