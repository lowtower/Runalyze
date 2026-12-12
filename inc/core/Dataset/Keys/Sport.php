<?php

declare(strict_types=1);

/**
 * This file contains class::Sport
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

/**
 * Dataset key: Sport
 *
 * @author Hannes Christiansen
 * @package Runalyze\Dataset\Keys
 */
class Sport extends AbstractKey
{
    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::SPORT;
    }

    /**
     * Is this key always shown?
     * @codeCoverageIgnore
     */
    public function mustBeShown(): bool
    {
        return true;
    }

    /**
     * Database key
     */
    public function column(): string
    {
        return 'sportid';
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('Sport');
    }

    /**
     * @codeCoverageIgnore
     */
    public function shortLabel(): string
    {
        return '';
    }

    /**
     * @codeCoverageIgnore
     */
    public function description(): string
    {
        return $this->translator->trans('The sports icon is shown.');
    }

    /**
     * Get string to display this dataset value
     */
    public function stringFor(DatasetContext $context): string
    {
        if ($context->hasSport()) {
            return $context->sport()
                ->icon()
                ->code();
        }

        return '';
    }
}
