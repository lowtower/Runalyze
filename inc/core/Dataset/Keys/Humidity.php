<?php

/**
 * This file contains class::Humidity
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

/**
 * Dataset key: Humidity
 *
 * @author Hannes Christiansen
 * @package Runalyze\Dataset\Keys
 */
class Humidity extends AbstractKey
{
    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::HUMIDITY;
    }

    /**
     * Database key
     */
    public function column(): string
    {
        return 'humidity';
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('Humidity');
    }

    /**
     * Get string to display this dataset value
     */
    public function stringFor(DatasetContext $context): string
    {
        if (
            ! $context->activity()
                ->weather()
                ->humidity()
                ->isUnknown()
            && (! $context->hasSport() || $context->sport()->isOutside())
        ) {
            return $context->activity()
                ->weather()
                ->humidity()
                ->string();
        }

        return '';
    }

    /**
     * @codeCoverageIgnore
     */
    public function cssClass(): string
    {
        return 'small';
    }
}
