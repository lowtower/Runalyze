<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Unit;

/**
 * Base unit: beats per minute
 */
final readonly class HeartRateUnit implements UnitInterface
{
    private function __construct(
        private string $appendix,
        private int $minimum,
        private int $range,
        private bool $percentage
    ) {}

    public static function beatsPerMinute(): self
    {
        return new self('bpm', 0, 1, false);
    }

    public static function percentMaximum(int $maximalHeartRate): self
    {
        return new self('%HRmax', 0, $maximalHeartRate, true);
    }

    public static function percentReserve(int $maximalHeartRate, int $restingHeartRate): self
    {
        return new self('%HRreserve', $restingHeartRate, $maximalHeartRate - $restingHeartRate, true);
    }

    /**
     * @return bool true if a value of 1.0 is 100 %
     */
    public function isPercentage(): bool
    {
        return $this->percentage;
    }

    public function getAppendix(): string
    {
        return $this->appendix;
    }

    public function fromBaseUnit(float $valueInBaseUnit): float
    {
        return $this->range === 0 ? 0.0 : ($valueInBaseUnit - $this->minimum) / $this->range;
    }

    public function toBaseUnit(float $valueInThisUnit): float
    {
        return $this->minimum + $valueInThisUnit * $this->range;
    }

    public function getDecimals(): null
    {
        return null;
    }
}
