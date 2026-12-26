<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity;

use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Duration;

final class DemandedPace
{
    /**
     * Pace that is named in a title, e.g. 3:20 in '6x1000m in 3:20, 400m pauses'
     *
     * @return float [s/km], 0.0 if the title names no pace
     */
    public static function fromTitle(string $title): float
    {
        if (preg_match('/ in (\d[:\d]*)/', $title, $matches) !== 1) {
            return 0.0;
        }

        return new Duration($matches[1])->seconds();
    }
}
