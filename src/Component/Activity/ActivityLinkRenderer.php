<?php

declare(strict_types=1);

namespace App\Component\Activity;

final class ActivityLinkRenderer
{
    /**
     * Render an activity link with an existing HTML label.
     */
    public static function link(int $id, string $html): string
    {
        return '<a class="training " href="activity/' . $id . '" rel="' . $id . '">' . $html . '</a>';
    }
}
