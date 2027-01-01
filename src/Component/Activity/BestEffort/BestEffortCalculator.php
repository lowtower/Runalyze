<?php

declare(strict_types=1);

namespace App\Component\Activity\BestEffort;

use App\Bridge\Activity\Calculation\GradientCalculator;
use App\Component\Activity\Data\TrackSeries;
use App\Component\Math\SubSegmentMaximization;
use App\Component\Running\Minetti;

/**
 * Finds the best efforts of an activity for fixed distances and durations.
 *
 * Pauses count as time without movement, otherwise intervals with pauses in between would look like one long effort.
 */
final readonly class BestEffortCalculator
{
    /**
     * From 400 m to the marathon [m]
     */
    public const array DISTANCES = [400, 800, 1000, 1609, 3000, 5000, 10000, 21097, 42195];

    /**
     * From 30 seconds to 2 hours [s]
     */
    public const array DURATIONS = [30, 60, 120, 300, 600, 1200, 1800, 3600, 7200];

    /**
     * The energy cost was measured up to this gradient, steeper values are mostly errors of the elevation [%]
     */
    private const float MAXIMAL_GRADIENT = 45.0;

    /**
     * Sums of whole centimeters and hundredths of a second have no rounding errors.
     */
    private const int PRECISION = 100;

    /**
     * Larger values result from defective data and cannot be stored.
     */
    private const float MAXIMAL_VALUE = 99_999_999.0;

    /**
     * @param bool $withPower turn it off if the power is only estimated
     * @param array<int, float|int|numeric-string|null> $elevations [m], without them the course counts as flat
     * @return list<BestEffortResult>
     */
    public function calculate(TrackSeries $series, bool $withPower = true, array $elevations = []): array
    {
        if (! $series->has(TrackSeries::TIME)) {
            return [];
        }

        $durations = $this->durationsWithPauses($series);
        $results = [];

        if ($series->has(TrackSeries::DISTANCE)) {
            $distances = $this->differences($series->distance(), 1000);

            $fastest = new SubSegmentMaximization($durations, $distances, $this->scaled(self::DISTANCES));
            $fastest->minimize();

            $fastestOnFlatCourse = new SubSegmentMaximization($this->durationsWithPauses($series, $elevations), $distances, $this->scaled(CriticalSpeed::DISTANCES));
            $fastestOnFlatCourse->minimize();

            $farthest = new SubSegmentMaximization($distances, $durations, $this->scaled(self::DURATIONS));
            $farthest->maximize();

            $results = [
                ...$this->results(BestEffortType::Distance, self::DISTANCES, $fastest),
                ...$this->results(BestEffortType::GradeAdjusted, CriticalSpeed::DISTANCES, $fastestOnFlatCourse),
                ...$this->results(BestEffortType::Duration, self::DURATIONS, $farthest),
            ];
        }

        if ($withPower && $series->has(TrackSeries::POWER)) {
            $energy = array_map(
                static fn (float|int|string|null $power, int $duration): float => (float) $power * $duration,
                $series->power(),
                $this->differences($series->time())
            );
            $strongest = new SubSegmentMaximization($energy, $durations, $this->scaled(self::DURATIONS));
            $strongest->maximize();

            $results = [
                ...$results,
                ...$this->results(BestEffortType::Power, self::DURATIONS, $strongest),
            ];
        }

        return $results;
    }

    /**
     * Only the time of the movement is converted to a flat course.
     *
     * @param array<int, float|int|numeric-string|null> $elevations [m]
     * @return array<int, int> [s/100]
     */
    private function durationsWithPauses(TrackSeries $series, array $elevations = []): array
    {
        $times = array_values($series->time());
        $durations = $this->differences($times);

        if (count($elevations) === count($times)) {
            $minetti = new Minetti();
            $durations = array_map(
                static fn (int $duration, float $gradient): int => (int) round($duration * $minetti->getTimeFactor(max(-self::MAXIMAL_GRADIENT, min(self::MAXIMAL_GRADIENT, $gradient)) / 100)),
                $durations,
                new GradientCalculator()->calculate($elevations, $series->distance())
            );
        }

        foreach ($series->pauses() as $pause) {
            $index = array_find_key($times, static fn (float|int|string|null $time): bool => $time > $pause->getTimeIndex());

            if ($index !== null) {
                $durations[$index] += (int) round(self::PRECISION * $pause->getDuration());
            }
        }

        return $durations;
    }

    /**
     * @param array<int, float|int|numeric-string|null> $values
     * @return list<int>
     */
    private function differences(array $values, int $factor = 1): array
    {
        $previous = 0;
        $differences = [];

        foreach ($values as $value) {
            $current = (int) round(self::PRECISION * $factor * (float) $value);
            $differences[] = $current - $previous;
            $previous = $current;
        }

        return $differences;
    }

    /**
     * @param list<int> $lengths
     * @return list<int>
     */
    private function scaled(array $lengths): array
    {
        return array_map(static fn (int $length): int => self::PRECISION * $length, $lengths);
    }

    /**
     * @param list<int> $lengths
     * @return list<BestEffortResult>
     */
    private function results(BestEffortType $type, array $lengths, SubSegmentMaximization $segments): array
    {
        $results = [];

        foreach ($lengths as $index => $length) {
            if (! $segments->hasMaximumForLengthIndex($index)) {
                continue;
            }

            $value = $segments->getMaximumForLengthIndex($index) / self::PRECISION;

            if ($type === BestEffortType::Power) {
                $value /= $length;
            }

            $value = round($value, 2);

            if ($value > 0 && $value <= self::MAXIMAL_VALUE) {
                $results[] = new BestEffortResult($type, $length, $value);
            }
        }

        return $results;
    }
}
