<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Data;

/**
 * Loop through trackdata object
 */
final class TrackSeriesLoop extends AbstractSeriesLoop
{
    public function __construct(
        private readonly TrackSeries $track
    ) {
        parent::__construct($track);
    }

    /**
     * Current time
     */
    public function time(): int
    {
        return (int) $this->current(TrackSeries::TIME);
    }

    /**
     * Current distance
     */
    public function distance(): float
    {
        return (float) $this->current(TrackSeries::DISTANCE);
    }

    /**
     * Alias for <code>moveDistance(1.0)</code>
     */
    public function nextKilometer(): bool
    {
        $this->moveDistance(1.0);

        return $this->isAtEnd();
    }

    /**
     * @throws \InvalidArgumentException without time values
     */
    public function moveToTime(int $seconds): void
    {
        $this->moveTo(TrackSeries::TIME, $seconds);
    }

    /**
     * @throws \InvalidArgumentException without distance values
     */
    public function moveDistance(float $kilometer): void
    {
        $this->move(TrackSeries::DISTANCE, $kilometer);
    }

    /**
     * @throws \InvalidArgumentException without distance values
     */
    public function moveToDistance(float $kilometer): void
    {
        $this->moveTo(TrackSeries::DISTANCE, $kilometer);
    }

    public function average(string $key): ?float
    {
        if ($this->LastIndex < $this->Index && $this->Object->has(TrackSeries::TIME) && $this->Object->has($key)) {
            if ($key === TrackSeries::PACE) {
                return $this->track->hasTheoreticalPace() ? $this->averageTheoreticalPace() : $this->averagePace();
            }

            $lastTime = $this->Object->at($this->LastIndex, TrackSeries::TIME);
            $totalTime = 0;
            $sum = null;

            for ($i = $this->LastIndex + 1; $i <= $this->Index; ++$i) {
                $currentTime = $this->Object->at($i, TrackSeries::TIME);

                // #TSC check if we have a value -> if not don't summarize/avg and set not the total time
                // this functionality builds the avg of an timerange for the plot. if we have no "full" values for the given timerange, we must
                // build the avg with a "limited" totalTime; the goal is to show the plot-line only for "not null values".
                $val = $this->Object->at($i, $key);
                if ($val !== null && is_numeric($val)) {
                    $sum += $val * ($currentTime - $lastTime);
                    $totalTime += $currentTime - $lastTime;
                }

                $lastTime = $currentTime;
            }

            if ($sum !== null) {
                if ($totalTime == 0) {
                    return $sum / ($this->Index - $this->LastIndex);
                }

                return $sum / $totalTime;
            }

            // for the considered timerange we have no values, return null instead of a wrong 0 - which leads in a 0-line wrong plot
            return null;
        }

        return parent::average($key);
    }

    public function averagePace(): float
    {
        $totalTime = $this->difference(TrackSeries::TIME);
        $totalDistance = $this->difference(TrackSeries::DISTANCE);

        return $totalDistance > 0 ? $totalTime / $totalDistance : 0;
    }

    public function averageTheoreticalPace(): float
    {
        $lastTime = $this->Object->at($this->LastIndex, TrackSeries::TIME);
        $totalTime = 0;
        $totalDistance = 0;

        for ($i = $this->LastIndex + 1; $i <= $this->Index; ++$i) {
            $currentPace = $this->Object->at($i, TrackSeries::PACE);
            $currentTime = $this->Object->at($i, TrackSeries::TIME);
            $totalTime += $currentTime - $lastTime;

            if ($currentPace > 0) {
                $totalDistance += ($currentTime - $lastTime) / $currentPace;
            }

            $lastTime = $currentTime;
        }

        return $totalDistance > 0 ? $totalTime / $totalDistance : 0;
    }

    protected function createNewObject(array $data): TrackSeries
    {
        return new TrackSeries($data);
    }

    /**
     * @param int|float $seconds
     */
    public function moveToTimeBeforeOrAt($seconds): void
    {
        $this->moveTo(TrackSeries::TIME, $seconds, self::BOUNDARY_AT_OR_BEFORE_IF_POSSIBLE);
    }
}
