<?php

declare(strict_types=1);

namespace App\Component\Activity\Tool;

use App\Bridge\Activity\Calculation\GradientCalculator;
use App\Component\Activity\Data\TrackSeries;
use App\Component\Running\Minetti;

/**
 * Compares the output (speed or power) per heart beat of the first and the second half of a long and steady activity.
 *
 * @see https://www.trainingpeaks.com/learn/articles/aerobic-endurance-and-decoupling/
 */
final readonly class AerobicDecoupling
{
    /**
     * Runs of one to two hours are the practical range according to TrainingPeaks [s]
     */
    private const int MINIMAL_DURATION = 3600;

    /**
     * Steady rides have a variability index of up to 1.02, flat races up to 1.06.
     *
     * @see https://help.trainingpeaks.com/hc/en-us/articles/204071734-Variability-Index-VI
     */
    private const float MAXIMAL_VARIABILITY_INDEX = 1.05;

    /**
     * Smoothing of the output for the variability index [s]
     */
    private const int SMOOTHING_DURATION = 30;

    /**
     * The energy cost was measured up to this gradient, steeper values are mostly errors of the elevation [%]
     */
    private const float MAXIMAL_GRADIENT = 45.0;

    /**
     * @param float $firstOutput [m/s or W]
     * @param float $secondOutput [m/s or W]
     * @param float $firstHeartRate [bpm]
     * @param float $secondHeartRate [bpm]
     * @param array<int, float> $outputPerHeartRate by the end of each interval [s]
     */
    private function __construct(
        public float $firstOutput,
        public float $secondOutput,
        public float $firstHeartRate,
        public float $secondHeartRate,
        public int $duration,
        public array $outputPerHeartRate
    ) {}

    /**
     * @param array<int, float|int|numeric-string|null> $elevations [m], without them the course counts as flat
     */
    public static function ofPace(TrackSeries $series, array $elevations = []): ?self
    {
        if (! $series->has(TrackSeries::DISTANCE)) {
            return null;
        }

        $distances = array_values($series->distance());
        $gradients = count($elevations) === count($distances) ? new GradientCalculator()->calculate($elevations, $distances) : [];
        $minetti = new Minetti();
        $previous = 0.0;
        $work = [];
        foreach ($distances as $index => $distance) {
            $gradient = max(-self::MAXIMAL_GRADIENT, min(self::MAXIMAL_GRADIENT, $gradients[$index] ?? 0.0));
            $work[] = 1000 * ((float) $distance - $previous) / $minetti->getTimeFactor($gradient / 100);
            $previous = (float) $distance;
        }

        return self::calculate($series, $work);
    }

    public static function ofPower(TrackSeries $series): ?self
    {
        if (! $series->has(TrackSeries::POWER) || ! $series->has(TrackSeries::TIME)) {
            return null;
        }

        return self::calculate($series, array_map(
            static fn (float|int|string|null $power, int $duration): float => (float) $power * $duration,
            array_values($series->power()),
            self::durations($series)
        ));
    }

    /**
     * @return float share of the output per heart beat that is lost in the second half [%]
     */
    public function percentage(): float
    {
        return 100 * (1 - $this->secondOutputPerHeartRate() / $this->firstOutputPerHeartRate());
    }

    public function firstOutputPerHeartRate(): float
    {
        return $this->firstOutput / $this->firstHeartRate;
    }

    public function secondOutputPerHeartRate(): float
    {
        return $this->secondOutput / $this->secondHeartRate;
    }

    /**
     * @param list<float> $work output multiplied with the duration of each point
     */
    private static function calculate(TrackSeries $series, array $work): ?self
    {
        if (! $series->has(TrackSeries::TIME) || ! $series->has(TrackSeries::HEARTRATE)) {
            return null;
        }

        $durations = self::durations($series);
        $total = array_sum($durations);
        if ($total < self::MINIMAL_DURATION) {
            return null;
        }

        $chartInterval = intdiv($total, self::MINIMAL_DURATION) * 60 + 60;
        $halves = [[0, 0.0, 0.0], [0, 0.0, 0.0]];
        $smoothed = [];
        $intervals = [];
        $time = 0;
        foreach (array_values($series->heartRate()) as $index => $heartRate) {
            $middle = $time + intdiv($durations[$index], 2);
            $time += $durations[$index];
            if ((float) $heartRate <= 0.0) {
                continue;
            }

            self::add($halves[2 * $middle < $total ? 0 : 1], $durations[$index], $work[$index], (float) $heartRate);
            self::add($smoothed[intdiv($middle, self::SMOOTHING_DURATION)], $durations[$index], $work[$index], (float) $heartRate);
            self::add($intervals[intdiv($middle, $chartInterval)], $durations[$index], $work[$index], (float) $heartRate);
        }

        [[$firstDuration, $firstWork, $firstBeats], [$secondDuration, $secondWork, $secondBeats]] = $halves;
        if ($firstWork <= 0.0 || $secondWork <= 0.0 || $firstDuration + $secondDuration < self::MINIMAL_DURATION) {
            return null;
        }

        if (self::variabilityIndex($smoothed) > self::MAXIMAL_VARIABILITY_INDEX) {
            return null;
        }

        $outputPerHeartRate = [];
        foreach ($intervals as $number => [, $intervalWork, $beats]) {
            if ($beats > 0.0) {
                $outputPerHeartRate[min($total, ($number + 1) * $chartInterval)] = $intervalWork / $beats;
            }
        }

        return new self(
            $firstWork / $firstDuration,
            $secondWork / $secondDuration,
            $firstBeats / $firstDuration,
            $secondBeats / $secondDuration,
            $total,
            $outputPerHeartRate
        );
    }

    /**
     * @param array{int, float, float}|null $sum duration, output and heart rate multiplied with the duration
     * @param-out array{int, float, float} $sum
     */
    private static function add(?array &$sum, int $duration, float $work, float $heartRate): void
    {
        $sum = [($sum[0] ?? 0) + $duration, ($sum[1] ?? 0.0) + $work, ($sum[2] ?? 0.0) + $heartRate * $duration];
    }

    /**
     * Normalized output divided by the average output, 1 for a constant output
     *
     * @param array<int, array{int, float, float}> $intervals
     */
    private static function variabilityIndex(array $intervals): float
    {
        $duration = 0;
        $work = 0.0;
        $powers = 0.0;
        foreach ($intervals as [$intervalDuration, $intervalWork]) {
            if ($intervalDuration > 0) {
                $duration += $intervalDuration;
                $work += $intervalWork;
                $powers += $intervalDuration * ($intervalWork / $intervalDuration) ** 4;
            }
        }

        return ($powers / $duration) ** 0.25 / ($work / $duration);
    }

    /**
     * @return list<int> [s]
     */
    private static function durations(TrackSeries $series): array
    {
        $previous = 0;
        $durations = [];
        foreach ($series->time() as $time) {
            $durations[] = (int) $time - $previous;
            $previous = (int) $time;
        }

        return $durations;
    }
}
