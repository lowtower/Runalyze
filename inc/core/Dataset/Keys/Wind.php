<?php

declare(strict_types=1);

/**
 * This file contains class::Wind
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WindIcon;
use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

/**
 * Dataset key: Wind
 *
 * @author Hannes Christiansen
 * @package Runalyze\Dataset\Keys
 */
class Wind extends AbstractKey
{
    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::WIND;
    }

    /**
     * Database key
     */
    public function column(): array
    {
        return ['wind_speed', 'wind_deg'];
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('Wind');
    }

    /**
     * Get string to display this dataset value
     */
    public function stringFor(DatasetContext $context): string
    {
        $weather = $context->weather();

        if (
            (! $weather->windSpeed()->isUnknown() || ! $weather->windDegree()->isUnknown())
            && (! $context->hasSport() || $context->sport()->isOutside())
        ) {
            return new WindIcon($weather->windSpeed(), $weather->windDegree(), $this->translator)->code();
        }

        return '';
    }
}
