<?php

declare(strict_types=1);

/**
 * This file contains class::Gradient
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Dataset\SummaryMode;

/**
 * Dataset key: Gradient
 *
 * @author Hannes Christiansen
 * @author Michael Pohl
 * @package Runalyze\Dataset\Keys
 */
class Gradient extends AbstractKey
{
    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::GRADIENT;
    }

    /**
     * Database key
     */
    public function column(): array
    {
        return ['elevation', 'distance'];
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('Gradient');
    }

    /**
     * @codeCoverageIgnore
     */
    public function shortLabel(): string
    {
        return $this->translator->trans('Grad.');
    }

    /**
     * @codeCoverageIgnore
     */
    public function description(): string
    {
        return $this->translator->trans('The gradient describes the ratio of elevation gain (or less) and distance. Dividing total elevation by total distance gives this value.');
    }

    /**
     * Get string to display this dataset value
     */
    public function stringFor(DatasetContext $context): string
    {
        if ($context->activity()->elevation() > 0 && $context->activity()->distance() > 0) {
            return $context->dataview()
                ->gradientInPercent();
        }

        return '';
    }

    /**
     * @return int see \Runalyze\Dataset\SummaryMode for enum
     */
    public function summaryMode(): int
    {
        return SummaryMode::NO;
    }

    /**
     * @codeCoverageIgnore
     */
    public function cssClass(): string
    {
        return 'small';
    }
}
