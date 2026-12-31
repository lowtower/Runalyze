<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Component\Date\LocalTime;

final readonly class MonthDistance
{
    /**
     * @param float $distance [km]
     */
    public function __construct(
        public LocalTime $start,
        public float $distance
    ) {}

    public function end(): LocalTime
    {
        return $this->start->endOfMonth();
    }
}
