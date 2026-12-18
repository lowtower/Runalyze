<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Value;

use Runalyze\Athlete;
use Runalyze\Bundle\CoreBundle\Component\Configuration\Parameter\HeartRateUnit;

/**
 * @author Hannes Christiansen
 */
class HeartRate
{
    /**
     * @param ?float $value Heart rate in beats per minute
     * @param ?HeartRateUnit $preferredUnit Defaults to percentage of maximum heart rate when available
     */
    public function __construct(
        private ?float $value,
        private readonly ?Athlete $athlete = null,
        private readonly ?HeartRateUnit $preferredUnit = null
    ) {}

    public function setBPM(?float $value): void
    {
        $this->value = $value;
    }

    public function string(): string
    {
        if ($this->preferredUnit?->isHRreserve() && $this->canShowInHRrest()) {
            return $this->asHRrest();
        }

        if (($this->preferredUnit === null || ! $this->preferredUnit->isBPM()) && $this->canShowInHRmax()) {
            return $this->asHRmax();
        }

        return $this->asBPM();
    }

    public function asBPM(): string
    {
        return $this->inBPM() . '&nbsp;bpm';
    }

    /**
     * As [%HRmax]
     * Check first 'canShowInHRmax'!
     */
    public function asHRmax(): string
    {
        return $this->inHRmax() . '&nbsp;%';
    }

    /**
     * Percentage of heart rate reserve
     * Check first 'canShowInHRrest'!
     */
    public function asHRrest(): string
    {
        return $this->inHRrest() . '&nbsp;%';
    }

    /**
     * Value in [bpm]
     */
    public function inBPM(): ?int
    {
        return $this->value !== null ? (int) round($this->value) : null;
    }

    /**
     * Value in [%HRmax]
     */
    public function inHRmax(): ?float
    {
        $maximum = $this->getHRmax();

        return $this->value !== null && $maximum !== null && $maximum > 0 ? round(100 * $this->value / $maximum) : null;
    }

    /**
     * Percentage of heart rate reserve
     */
    public function inHRrest(): ?float
    {
        $maximum = $this->getHRmax();
        $resting = $this->getHRrest();

        if ($this->value === null || $maximum === null || $resting === null || $resting <= 0 || $resting >= $maximum) {
            return null;
        }

        return round(100 * ($this->value - $resting) / ($maximum - $resting));
    }

    /**
     * Value in [%] depending on preferred unit
     */
    public function inPercent(): ?float
    {
        if ($this->preferredUnit?->isHRreserve() && $this->canShowInHRrest()) {
            return $this->inHRrest();
        }

        return $this->inHRmax();
    }

    public function canShowInHRmax(): bool
    {
        $maximum = $this->getHRmax();

        return $maximum !== null && $maximum > 0;
    }

    public function canShowInHRrest(): bool
    {
        $maximum = $this->getHRmax();
        $resting = $this->getHRrest();

        return $maximum !== null && $resting !== null && $resting > 0 && $resting < $maximum;
    }

    public function getHRmax(): ?int
    {
        return $this->athlete?->maximalHR();
    }

    public function getHRrest(): ?int
    {
        return $this->athlete?->restingHR();
    }
}
