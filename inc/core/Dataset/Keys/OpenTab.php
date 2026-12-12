<?php

declare(strict_types=1);

/**
 * This file contains class::StrideLength
 * @package Runalyze
 */

namespace Runalyze\Dataset\Keys;

use Runalyze\Bundle\CoreBundle\Component\Dataset\DatasetContext;

/**
 * Dataset key: OpenTab
 * Open the activity in a new Browser tab/window
 *
 * @author TSC
 * @package Runalyze\Dataset\Keys
 */
class OpenTab extends AbstractKey
{
    /**
     * Enum id
     */
    public function id(): int
    {
        return \Runalyze\Dataset\Keys::OPEN_TAB;
    }

    /**
     * Database key
     */
    public function column(): string
    {
        return '';
    }

    public function isInDatabase(): bool
    {
        return false;
    }

    /**
     * @codeCoverageIgnore
     */
    public function label(): string
    {
        return $this->translator->trans('Open new tab');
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
    public function hasPrivacyOption(): bool
    {
        return false;
    }

    /**
     * @codeCoverageIgnore
     */
    public function description(): string
    {
        return $this->translator->trans(
            'Open the activity in a new browser tab/window'
        );
    }

    /**
     * Get string to display this dataset value
     */
    public function stringFor(DatasetContext $context): string
    {
        $id = $context->activity()
            ->id();
        if ($id > 0) {
            return '<a href="/dashboard?id=' . $id . '#statistics-scrolltag" target="_blank" data-runalyze-stop-propagation>' . $this->getCodeForIcon() . '</a>';
        }

        return '';
    }

    public function stringForExample(DatasetContext $context): string
    {
        return '<span class="link">' . $this->getCodeForIcon() . '</span>';
    }

    protected function getCodeForIcon(): string
    {
        return '<i class="fa far fa-fw fa-external-link-alt" style="font-weight: 900;"></i>';
    }

    /**
     * @codeCoverageIgnore
     */
    public function cssClass(): string
    {
        return 'small';
    }
}
