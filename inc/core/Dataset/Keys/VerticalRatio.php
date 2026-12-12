<?php

declare(strict_types=1);

/**
 * This file contains class::VerticalRatio
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Dataset\SummaryMode;

/**
 * Dataset key: VerticalRatio
 *
 * @author Hannes Christiansen
 * @package Runalyze\Dataset\Keys
 */
class VerticalRatio extends AbstractKey
{
    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::VERTICAL_RATIO;
    }

    /**
     * Database key
     */
    public function column(): string
    {
        return 'vertical_ratio';
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('Vertical ratio');
    }

    /**
     * @codeCoverageIgnore
     */
    public function description(): string
    {
        return $this->translator->trans('Vertical ratio is the ratio of vertical oscillation to stride length.');
    }

    /**
     * Get string to display this dataset value
     */
    public function stringFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->verticalRatio();
    }

    /**
     * @return int see \Runalyze\Dataset\SummaryMode for enum
     */
    public function summaryMode(): int
    {
        return SummaryMode::AVG;
    }

    /**
     * @codeCoverageIgnore
     */
    public function cssClass(): string
    {
        return 'small';
    }
}
