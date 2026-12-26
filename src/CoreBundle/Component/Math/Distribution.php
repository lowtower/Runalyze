<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Math;

/**
 * Statistics of weighted values
 */
final readonly class Distribution
{
    /**
     * @var array<int|string, float|int>
     */
    private array $histogram;

    /**
     * @param array<int|string, float|int> $histogram value => weight
     */
    public function __construct(array $histogram)
    {
        ksort($histogram);
        $this->histogram = $histogram;
    }

    /**
     * Every value counts once, missing values are ignored
     *
     * @param array<int|string, float|int|numeric-string|null> $values
     */
    public static function fromValues(array $values): self
    {
        return new self(array_count_values(array_map(
            strval(...),
            array_filter($values, static fn (float|int|string|null $value): bool => $value !== null)
        )));
    }

    /**
     * Every value is weighted by the time since the previous point, missing values are ignored
     *
     * @param array<int, float|int|numeric-string|null> $values
     * @param array<int, float|int|numeric-string|null> $time ascending
     * @throws \InvalidArgumentException
     */
    public static function fromTimeSeries(array $values, array $time): self
    {
        if ($time === []) {
            throw new \InvalidArgumentException('Time array must not be empty.');
        }

        if (count($time) < count($values)) {
            throw new \InvalidArgumentException('Time array must be at least as large as data array.');
        }

        $histogram = [];
        $previousTime = 0;

        foreach ($time as $i => $currentTime) {
            if ($currentTime < $previousTime) {
                throw new \InvalidArgumentException('Time values must be ordered ascending.');
            }

            if (isset($values[$i])) {
                $value = (string) $values[$i];
                $histogram[$value] = ($histogram[$value] ?? 0) + $currentTime - $previousTime;
            }

            $previousTime = $currentTime;
        }

        return new self($histogram);
    }

    public function withoutZero(): self
    {
        $histogram = $this->histogram;
        unset($histogram[0]);

        return new self($histogram);
    }

    /**
     * @return array<int|string, float|int> value => weight, ordered by value
     */
    public function histogram(): array
    {
        return $this->histogram;
    }

    public function isEmpty(): bool
    {
        return $this->histogram === [];
    }

    public function min(): float
    {
        return (float) array_key_first($this->histogram);
    }

    public function max(): float
    {
        return (float) array_key_last($this->histogram);
    }

    public function mean(): float
    {
        $weight = array_sum($this->histogram);

        if ($weight <= 0) {
            return 0.0;
        }

        $sum = 0.0;
        foreach ($this->histogram as $value => $count) {
            $sum += (float) $value * $count;
        }

        return $sum / $weight;
    }

    public function median(): float
    {
        return $this->quantile(0.5);
    }

    /**
     * @param float $alpha 0.0 to 1.0
     */
    public function quantile(float $alpha): float
    {
        $requiredWeight = $alpha * array_sum($this->histogram);
        $weight = 0;

        foreach ($this->histogram as $value => $count) {
            $weight += $count;

            if ($weight >= $requiredWeight) {
                return (float) $value;
            }
        }

        return $this->max();
    }

    /**
     * Most common value, the smallest one if there are several
     */
    public function mode(): float
    {
        return $this->histogram === [] ? 0.0 : (float) array_search(max($this->histogram), $this->histogram, true);
    }

    public function variance(): float
    {
        $weight = array_sum($this->histogram);

        if ($weight <= 0) {
            return 0.0;
        }

        $mean = $this->mean();
        $sum = 0.0;
        foreach ($this->histogram as $value => $count) {
            $sum += $count * ((float) $value - $mean) ** 2;
        }

        return $sum / $weight;
    }

    public function stdDev(): float
    {
        return sqrt($this->variance());
    }

    /**
     * @return float 0.0 if the mean is zero
     */
    public function coefficientOfVariation(): float
    {
        $mean = $this->mean();

        return $mean === 0.0 ? 0.0 : $this->stdDev() / $mean;
    }
}
