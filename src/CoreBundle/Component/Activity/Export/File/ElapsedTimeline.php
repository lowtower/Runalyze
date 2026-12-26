<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Export\File;

use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Activity\Pause\Pause;

/**
 * Track data contains the active time of every point. Exported files need the elapsed time including pauses.
 */
final readonly class ElapsedTimeline
{
    /**
     * @param array<int, int> $elapsedTimes elapsed time of every point [s]
     * @param array<int, Pause> $pauses pauses in elapsed time, the key is the index of the first point after the pause
     */
    private function __construct(
        private array $elapsedTimes,
        private array $pauses
    ) {}

    public static function fromTrackdata(TrackSeries $trackdata): self
    {
        $times = $trackdata->has(TrackSeries::TIME) ? array_values($trackdata->time()) : [];
        $pending = array_filter($trackdata->pauses()->getElements(), static fn (Pause $pause): bool => $pause->getDuration() > 0);
        usort($pending, static fn (Pause $a, Pause $b): int => $a->getTimeIndex() <=> $b->getTimeIndex());

        $elapsedTimes = [];
        $pauses = [];
        $pausedTime = 0;
        $previousTime = null;

        foreach ($times as $index => $time) {
            $time = (int) $time;
            $start = null;
            $duration = 0;

            while ($pending !== [] && ($pending[0]->getTimeIndex() < $time || ($pending[0]->getTimeIndex() === $time && $previousTime === $time && $duration === 0))) {
                $pause = array_shift($pending);
                $start ??= $pause->getTimeIndex() + $pausedTime;
                $duration += (int) round($pause->getDuration());
            }

            if ($start !== null && $duration > 0) {
                $pauses[$index] = new Pause($start, $duration);
                $pausedTime += $duration;
            }

            $elapsedTimes[$index] = $time + $pausedTime;
            $previousTime = $time;
        }

        return new self($elapsedTimes, $pauses);
    }

    public function elapsedTimeAt(int $index): int
    {
        return $this->elapsedTimes[$index] ?? 0;
    }

    public function hasPauseBefore(int $index): bool
    {
        return isset($this->pauses[$index]);
    }

    /**
     * Elapsed time that the point would have without the pause directly before it.
     */
    public function elapsedTimeWithoutPauseBefore(int $index): int
    {
        return $this->elapsedTimeAt($index) - (int) ($this->pauses[$index] ?? null)?->getDuration();
    }

    /**
     * @return array<int, Pause>
     */
    public function pauses(): array
    {
        return $this->pauses;
    }
}
