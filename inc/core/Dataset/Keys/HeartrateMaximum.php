<?php

declare(strict_types=1);

/**
 * This file contains class::HeartrateMaximum
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Dataset\SummaryMode;

/**
 * Dataset key: HeartrateMaximum
 *
 * @author Hannes Christiansen
 * @package Runalyze\Dataset\Keys
 */
class HeartrateMaximum extends AbstractKey
{
    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::HEARTRATE_MAX;
    }

    /**
     * Database key
     */
    public function column(): string
    {
        return 'pulse_max';
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('max.') . ' ' . $this->translator->trans('Heart rate');
    }

    /**
     * @codeCoverageIgnore
     */
    public function shortLabel(): string
    {
        return 'max. ' . $this->translator->trans('HR');
    }

    /**
     * Get string to display this dataset value
     */
    public function stringFor(DatasetContext $context): string
    {
        if ($context->activity()->hrMax() > 0) {
            return $context->dataview()
                ->hrMax()
                ->string();
        }

        return '';
    }

    /**
     * @return int see \Runalyze\Dataset\SummaryMode for enum
     */
    public function summaryMode(): int
    {
        return SummaryMode::MAX;
    }

    /**
     * @codeCoverageIgnore
     */
    public function cssClass(): string
    {
        return 'small';
    }

    /**
     * returns a value dependend CSS class and style.
     * #TSC
     * @return array{class: ?string, style: string}|null with key "class" and "style"
     */
    public function valueDependendCssStyle(DatasetContext $context): ?array
    {
        return HeartrateAverage::hrBarCssStyle($context->dataview()->hrMax(), 'bar red');
    }
}
