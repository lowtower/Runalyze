<?php

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Pause;

final class Pause
{
    /**
     * @var int|null [bpm]
     */
    private ?int $HeartRateAtStart = null;

    /**
     * @var int|null [bpm]
     */
    private ?int $HeartRateAtEnd = null;

    /**
     * @var int|null [bpm]
     */
    private ?int $HeartRateAtRecovery = null;

    /**
     * @var int|null [s]
     */
    private ?int $TimeUntilRecovery = null;

    /**
     * @var int|null relative to current baseline
     */
    private ?int $PerformanceCondition = null;

    /**
     * @param int $TimeIndex [s]
     * @param float $Duration [s]
     */
    public function __construct(
        private readonly int $TimeIndex,
        private readonly float $Duration
    ) {}

    /**
     * @return int [s]
     */
    public function getTimeIndex(): int
    {
        return $this->TimeIndex;
    }

    /**
     * @return float [s]
     */
    public function getDuration(): float
    {
        return $this->Duration;
    }

    /**
     * @param float|int|null $atStart [bpm]
     * @param float|int|null $atEnd [bpm]
     */
    public function setHeartRateDetails(float|int|null $atStart, float|int|null $atEnd): self
    {
        $this->HeartRateAtStart = $atStart === null ? null : (int) round($atStart);
        $this->HeartRateAtEnd = $atEnd === null ? null : (int) round($atEnd);

        return $this;
    }

    public function hasHeartRateDetails(): bool
    {
        return $this->HeartRateAtStart !== null && $this->HeartRateAtEnd !== null;
    }

    /**
     * @return int|null [bpm]
     */
    public function getHeartRateAtStart(): ?int
    {
        return $this->HeartRateAtStart;
    }

    /**
     * @return int|null [bpm]
     */
    public function getHeartRateAtEnd(): ?int
    {
        return $this->HeartRateAtEnd;
    }

    /**
     * @return int [bpm]
     */
    public function getHeartRateDifference(): int
    {
        return $this->HeartRateAtStart - $this->HeartRateAtEnd;
    }

    public function hasRecoveryDetails(): bool
    {
        return $this->HeartRateAtRecovery !== null && $this->TimeUntilRecovery !== null;
    }

    /**
     * @param int|null $heartRate [bpm]
     * @param int|null $timeUntilRecovery [s]
     */
    public function setRecoveryDetails(?int $heartRate, ?int $timeUntilRecovery): self
    {
        $this->HeartRateAtRecovery = $heartRate;
        $this->TimeUntilRecovery = $timeUntilRecovery;

        return $this;
    }

    /**
     * @return int|null [bpm]
     */
    public function getHeartRateAtRecovery(): ?int
    {
        return $this->HeartRateAtRecovery;
    }

    /**
     * @return int|null [s]
     */
    public function getTimeUntilRecovery(): ?int
    {
        return $this->TimeUntilRecovery;
    }

    /**
     * @param int|null $performanceCondition relative to current baseline
     */
    public function setPerformanceCondition(?int $performanceCondition): self
    {
        $this->PerformanceCondition = $performanceCondition;

        return $this;
    }

    public function hasPerformanceCondition(): bool
    {
        return $this->PerformanceCondition !== null;
    }

    /**
     * @return int|null relative to current baseline
     */
    public function getPerformanceCondition(): ?int
    {
        return $this->PerformanceCondition;
    }
}
