<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Component\Date\LocalTime;

final readonly class MonthOverview
{
    /**
     * @param non-empty-list<MonthDistance> $months in chronological order, the last one is the selected month
     */
    public function __construct(
        public array $months,
        public LocalTime $today,
        public DistanceGoal $goal
    ) {}

    public function selected(): MonthDistance
    {
        return array_last($this->months);
    }

    /**
     * Upper end of the scale, which leaves room for the labels.
     *
     * @return float [km]
     */
    public function scale(): float
    {
        $highest = max($this->goal->distance ?? 0.0, ...array_map(static fn (MonthDistance $month): float => $month->distance, $this->months));

        return $highest > 0.0 ? 1.05 * $highest : 1.0;
    }

    public function reachesGoal(MonthDistance $month): bool
    {
        return $this->goal->distance !== null && $month->distance >= $this->goal->distance;
    }

    /**
     * @return ?float [km] for each day from today until the end of the month, null if nothing is left to do
     */
    public function neededPerDay(): ?float
    {
        $month = $this->selected();

        if ($this->goal->distance === null || $this->reachesGoal($month) || $this->today->format('Y-m') !== $month->start->format('Y-m')) {
            return null;
        }

        $days = max(1, 1 + (int) $this->today->format('t') - (int) $this->today->format('j'));

        return ($this->goal->distance - $month->distance) / $days;
    }
}
