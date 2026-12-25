<?php

declare(strict_types=1);

/**
 * This file contains class::SharedLink
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;
use Runalyze\Bundle\CoreBundle\Component\Html\ActionIcon;

/**
 * Dataset key: SharedLink
 *
 * @author Hannes Christiansen
 * @package Runalyze\Dataset\Keys
 */
class SharedLink extends AbstractKey
{
    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::SHARED_LINK;
    }

    /**
     * Database key
     */
    public function column(): string
    {
        return 'is_public';
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('Public link');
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
        return $this->translator->trans(
            'You can decide for each activity whether it is visible for '
            . 'everybody or not. If it is public a linked icon is shown.'
        );
    }

    /**
     * Get string to display this dataset value
     */
    public function stringFor(DatasetContext $context): string
    {
        $url = $context->publicActivityUrl();

        return $url !== null ? '<a href="' . htmlspecialchars($url) . '" target="_blank">' . ActionIcon::LINK . '</a>' : '';
    }

    public function stringForExample(DatasetContext $context): string
    {
        return $context->activity()->isPublic() ? ActionIcon::LINK : '';
    }
}
