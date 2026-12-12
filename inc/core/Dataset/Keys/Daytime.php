<?php

declare(strict_types=1);

/**
 * This file contains class::Daytime
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Profile\View\DatasetPrivacyProfile;

/**
 * Dataset key: Daytime
 *
 * @author Hannes Christiansen
 * @package Runalyze\Dataset\Keys
 */
class Daytime extends AbstractKey
{
    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::DAYTIME;
    }

    /**
     * Database key
     */
    public function column(): string
    {
        return 'time';
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('Daytime');
    }

    /**
     * @codeCoverageIgnore
     */
    public function shortLabel(): string
    {
        return $this->translator->trans('Time');
    }

    /**
     * @codeCoverageIgnore
     */
    public function defaultPrivacy(): int
    {
        return DatasetPrivacyProfile::PRIVATE_KEY;
    }

    /**
     * @codeCoverageIgnore
     */
    public function description(): string
    {
        return $this->translator->trans('Exact daytime of the activity. (the date itself is always shown)');
    }

    /**
     * Get string to display this dataset value
     */
    public function stringFor(DatasetContext $context): string
    {
        return $context->dataview()
            ->daytime();
    }

    /**
     * @codeCoverageIgnore
     */
    public function cssClass(): string
    {
        return 'c';
    }
}
