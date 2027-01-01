<?php

declare(strict_types=1);

namespace App\Component\Activity\BestEffort;

enum BestEffortType: string
{
    /**
     * Shortest time [s] for a distance [m]
     */
    case Distance = 'distance';

    /**
     * Longest distance [m] within a duration [s]
     */
    case Duration = 'duration';

    /**
     * Highest average power [W] for a duration [s]
     */
    case Power = 'power';
}
