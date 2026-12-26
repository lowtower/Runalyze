<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

final class ActivityLinkRenderer
{
    /**
     * Render an activity link with an existing HTML label.
     */
    public static function link(int $id, string $html, bool $closeOverlay = false): string
    {
        return '<a class="training " href="activity/' . $id . '" rel="' . $id . '"'
            . ($closeOverlay ? ' data-runalyze-close-overlay' : '') . '>' . $html . '</a>';
    }
}
