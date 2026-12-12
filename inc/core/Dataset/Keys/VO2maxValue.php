<?php

declare(strict_types=1);

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Dataset\SummaryMode;

class VO2maxValue extends AbstractKey
{
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::VO2MAX_VALUE;
    }

    public function column(): string
    {
        if (\Runalyze\Configuration::VO2max($this->translator)->useElevationCorrection()) {
            return 'vo2max_with_elevation';
        }

        return 'vo2max';
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('Effective VO<sub>2</sub>max');
    }

    /**
     * @codeCoverageIgnore
     */
    public function shortLabel(): string
    {
        return 'VO<sub>2</sub>max';
    }

    /**
     * @codeCoverageIgnore
     */
    public function description(): string
    {
        return $this->translator->trans(
            'Estimated VO<sub>2</sub>max based on pace and heart rate. '
            . 'The value is slightly transparent if it is not used for your VO<sub>2</sub>max shape.'
        );
    }

    /**
     * Get string to display this dataset value
     */
    public function stringFor(DatasetContext $context): string
    {
        if ($context->isRunning() && $context->dataview()->usedVO2maxValue() > 0) {
            if (! $context->isShared() && $context->activity()->id() > 0) {
                if (! $context->activity()->usesVO2max()) {
                    return '<a class="window unimportant" href="activity/' . $context->activity()->id() . '/vo2max-info">' . $context->dataview()->vo2max()->value() . '</a>';
                }

                return '<a class="window" href="activity/' . $context->activity()->id() . '/vo2max-info">' . $context->dataview()->vo2max()->value() . '</a>';
            }

            return $context->dataview()
                ->vo2max()
                ->value();
        }

        return '';
    }

    /**
     * @return int see \Runalyze\Dataset\SummaryMode for enum
     */
    public function summaryMode(): int
    {
        return SummaryMode::VO2MAX;
    }
}
