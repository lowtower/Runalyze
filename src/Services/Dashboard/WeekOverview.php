<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Component\Activity\ActivitySummary;
use App\Component\Date\LocalTime;
use DateInterval;

final readonly class WeekOverview
{
    /**
     * @param list<ActivitySummary> $activities in chronological order
     * @param int $sportId sport of the goal and the totals
     * @param ?float $goal [km]
     */
    public function __construct(
        public LocalTime $start,
        public LocalTime $end,
        public LocalTime $today,
        public array $activities,
        public int $sportId,
        public string $sportName,
        public ?float $goal
    ) {}

    public function isCurrent(): bool
    {
        return $this->start <= $this->today && $this->today <= $this->end;
    }

    /**
     * The middle of the week has the number of the week, also if weeks start on Sunday.
     */
    public function number(): int
    {
        return (int) $this->start->add(new DateInterval('P3D'))->format('W');
    }

    public function previous(): LocalTime
    {
        return $this->start->sub(new DateInterval('P7D'));
    }

    public function next(): LocalTime
    {
        return $this->start->add(new DateInterval('P7D'));
    }

    /**
     * @return list<WeekOverviewDay>
     */
    public function days(): array
    {
        $today = $this->today->format('Y-m-d');

        return array_map(function (int $day) use ($today): WeekOverviewDay {
            $date = $this->start->add(new DateInterval('P' . $day . 'D'));
            $key = $date->format('Y-m-d');

            return new WeekOverviewDay(
                $date,
                array_values(array_filter($this->activities, static fn (ActivitySummary $activity): bool => $activity->time->format('Y-m-d') === $key)),
                $key === $today,
                $key > $today
            );
        }, range(0, 6));
    }

    /**
     * @return list<ActivitySummary>
     */
    public function sportActivities(): array
    {
        return array_values(array_filter($this->activities, fn (ActivitySummary $activity): bool => $activity->sportId === $this->sportId));
    }

    public function hasOtherSports(): bool
    {
        return count($this->sportActivities()) < count($this->activities);
    }

    public function latestActivity(): ?ActivitySummary
    {
        return array_last($this->activities);
    }

    /**
     * @return float [km]
     */
    public function distance(): float
    {
        return array_sum(array_map(static fn (ActivitySummary $activity): float => $activity->distance ?? 0.0, $this->sportActivities()));
    }

    /**
     * @return float [s]
     */
    public function duration(bool $allSports = false): float
    {
        return array_sum(array_map(static fn (ActivitySummary $activity): float => $activity->duration, $allSports ? $this->activities : $this->sportActivities()));
    }

    /**
     * @return int [m]
     */
    public function elevation(): int
    {
        return array_sum(array_map(static fn (ActivitySummary $activity): int => $activity->elevation ?? 0, $this->sportActivities()));
    }

    public function trimp(bool $allSports = false): int
    {
        return array_sum(array_map(static fn (ActivitySummary $activity): int => $activity->trimp ?? 0, $allSports ? $this->activities : $this->sportActivities()));
    }

    public function goalPercentage(): ?int
    {
        return $this->goal === null ? null : (int) floor(100 * $this->distance() / $this->goal);
    }

    /**
     * @return float [km]
     */
    public function remainingDistance(): float
    {
        return max(0.0, ($this->goal ?? 0.0) - $this->distance());
    }
}
