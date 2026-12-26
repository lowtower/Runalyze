<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Tool;

use Runalyze\Bundle\CoreBundle\Component\Account\Athlete;
use Runalyze\Bundle\CoreBundle\Component\Account\Gender;
use Runalyze\Bundle\CoreBundle\Component\Math\Distribution;

/**
 * Training impulse (TRIMP) with exponential weighting of the heart rate reserve.
 *
 * The base factor of 0.64 for men is adapted for women and unknown gender, so that the values have the same range for
 * everyone. The exponent for an unknown gender is the mean of the exponents for men and women.
 *
 * @see http://fellrnr.com/wiki/TRIMP
 */
final readonly class TrimpFormula
{
    private const int DEFAULT_MAXIMAL_HEART_RATE = 200;

    private const int DEFAULT_RESTING_HEART_RATE = 60;

    private float $factor;

    private float $exponent;

    private int $restingHeartRate;

    private int $heartRateReserve;

    /**
     * The defaults are used if the maximal heart rate is not above the resting heart rate.
     */
    public function __construct(Athlete $athlete)
    {
        [$this->factor, $this->exponent] = match ($athlete->gender) {
            Gender::Male => [0.64, 1.92],
            Gender::Female => [0.821776, 1.67],
            Gender::None => [0.725215, 1.795],
        };

        $maximum = $athlete->maximalHR ?? self::DEFAULT_MAXIMAL_HEART_RATE;
        $resting = $athlete->restingHR ?? self::DEFAULT_RESTING_HEART_RATE;

        if ($maximum <= $resting) {
            $maximum = self::DEFAULT_MAXIMAL_HEART_RATE;
            $resting = self::DEFAULT_RESTING_HEART_RATE;
        }

        $this->restingHeartRate = $resting;
        $this->heartRateReserve = $maximum - $resting;
    }

    /**
     * @param array<int|string, float|int|string> $durations heart rate [bpm] => duration [s]
     */
    public function valueFor(array $durations): float
    {
        $sum = 0.0;

        foreach ($durations as $heartRate => $duration) {
            $intensity = max(0, ((int) $heartRate - $this->restingHeartRate) / $this->heartRateReserve);
            $sum += (float) $duration / 60 * $intensity * exp($this->exponent * $intensity);
        }

        return $this->factor * $sum;
    }

    /**
     * @param array<int, float|int|numeric-string|null> $heartRates [bpm]
     * @param array<int, float|int|numeric-string|null> $times ascending [s], every point counts one second if empty
     * @throws \InvalidArgumentException
     */
    public function valueForTimeSeries(array $heartRates, array $times): float
    {
        if ($times !== [] && count($heartRates) !== count($times)) {
            throw new \InvalidArgumentException('Heart rate and duration array must be of equal size.');
        }

        $distribution = $times === []
            ? Distribution::fromValues($heartRates)
            : Distribution::fromTimeSeries($heartRates, $times);

        return $this->valueFor($distribution->histogram());
    }
}
