<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Component\Activity\ActivitySummary;
use App\Component\Date\LocalTime;

final readonly class WeekOverviewDay
{
    /**
     * @param list<ActivitySummary> $activities
     */
    public function __construct(
        public LocalTime $date,
        public array $activities,
        public bool $isToday,
        public bool $isFuture
    ) {}
}
