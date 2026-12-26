<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Performance;

/**
 * @see http://fellrnr.com/wiki/Training_Monotony
 */
final readonly class Monotony
{
    public const int DAYS = 7;

    private const float MAXIMUM = 10.0;

    private const float CRITICAL = 2.0;

    private float $average;

    private float $value;

    /**
     * @param array<int, float|int> $trimp one value per day, missing days are days without training
     */
    public function __construct(
        array $trimp,
        private float $maximumPerDay
    ) {
        $this->average = array_sum($trimp) / self::DAYS;
        $variance = 0.0;

        foreach (array_pad($trimp, self::DAYS, 0) as $value) {
            $variance += ($value - $this->average) ** 2 / self::DAYS;
        }

        $this->value = match (true) {
            $trimp === [] => 0.0,
            $variance <= 0.0 => self::MAXIMUM,
            default => max(0.0, min(self::MAXIMUM, $this->average / sqrt($variance))),
        };
    }

    public function value(): float
    {
        return $this->value;
    }

    public function trainingStrain(): float
    {
        return $this->average * self::DAYS * $this->value;
    }

    /**
     * @return float 50 for the critical value
     */
    public function valueAsPercentage(): float
    {
        return $this->value < self::CRITICAL
            ? 50.0 * $this->value / self::CRITICAL
            : 50.0 + 50.0 * ($this->value - self::CRITICAL) / (self::MAXIMUM - self::CRITICAL);
    }

    public function trainingStrainAsPercentage(): float
    {
        $maximum = $this->maximumPerDay * self::DAYS;

        return $maximum > 0 ? min(100.0, 100.0 * $this->trainingStrain() / $maximum) : 0.0;
    }
}
