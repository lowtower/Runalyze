<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Round;

use Runalyze\Bundle\CoreBundle\Component\Activity\Laps\LapIntensity;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Duration;

final class Round
{
    private LapIntensity $Intensity;

    /**
     * @param float $Distance [km]
     * @param float $Duration [s]
     */
    public function __construct(
        private float $Distance,
        private float $Duration,
        bool $isActive = true
    ) {
        $this->setActive($isActive);
    }

    /**
     * @param string $string intensity (optional), distance and duration, e.g. "R0.400|1:20"
     */
    public static function fromString(string $string): self
    {
        $intensity = LapIntensity::tryFrom(substr($string, 0, 1));
        $string = $intensity instanceof LapIntensity ? substr($string, 1) : $string;

        $round = new self(
            (float) strstr($string, '|', true),
            new Duration(substr((string) strrchr($string, '|'), 1))->seconds()
        );
        $round->setIntensity($intensity ?? LapIntensity::Active);

        return $round;
    }

    public function toString(): string
    {
        return $this->Intensity->value . number_format($this->Distance, 3, '.', '') . '|' . Duration::format($this->Duration);
    }

    public function setIntensity(LapIntensity $intensity): void
    {
        $this->Intensity = $intensity;
    }

    public function getIntensity(): LapIntensity
    {
        return $this->Intensity;
    }

    /**
     * @param float $distance [km]
     */
    public function setDistance(float $distance): void
    {
        $this->Distance = $distance;
    }

    /**
     * @return float [km]
     */
    public function getDistance(): float
    {
        return $this->Distance;
    }

    /**
     * @param float $duration [s]
     */
    public function setDuration(float $duration): void
    {
        $this->Duration = $duration;
    }

    /**
     * @return float [s]
     */
    public function getDuration(): float
    {
        return $this->Duration;
    }

    public function roundDuration(): void
    {
        $this->Duration = round($this->Duration);
    }

    public function setActive(bool $flag = true): void
    {
        $this->Intensity = $flag ? LapIntensity::Active : LapIntensity::Rest;
    }

    public function isActive(): bool
    {
        return $this->Intensity !== LapIntensity::Rest;
    }

    public function isEqualTo(self $other): bool
    {
        return
            $this->getDuration() === $other->getDuration()
            && $this->getDistance() === $other->getDistance()
            && $this->getIntensity() === $other->getIntensity()
        ;
    }
}
