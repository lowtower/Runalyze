<?php

declare(strict_types=1);

/**
 * This file contains class::Temperature
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Dataset\SummaryMode;

/**
 * Dataset key: Temperature
 *
 * @author Hannes Christiansen
 * @package Runalyze\Dataset\Keys
 */
class Temperature extends AbstractKey
{
    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::TEMPERATURE;
    }

    /**
     * Database key
     */
    public function column(): string
    {
        return 'temperature';
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('Temperature');
    }

    /**
     * @codeCoverageIgnore
     */
    public function shortLabel(): string
    {
        return $this->translator->trans('Temp.');
    }

    /**
     * Get string to display this dataset value
     */
    public function stringFor(DatasetContext $context): string
    {
        // #TSC show the temperatur in the dataset if temp is available; the original code only shows in case of "not indoor"
        if (! $context->weather()->temperature()->isEmpty()) {
            return $context->dataview()->temperature()->string();
        }

        return '';
    }

    /**
     * @return int see \Runalyze\Dataset\SummaryMode for enum
     */
    public function summaryMode(): int
    {
        return SummaryMode::AVG_WITH_ZERO;
    }

    /**
     * @codeCoverageIgnore
     */
    public function cssClass(): string
    {
        return 'small';
    }

    /**
     * @codeCoverageIgnore
     */
    public function defaultCssStyle(): string
    {
        return 'width:35px;';
    }
}
