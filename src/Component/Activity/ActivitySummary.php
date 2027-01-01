<?php

declare(strict_types=1);

namespace App\Component\Activity;

use App\Component\Date\LocalTime;
use App\Component\Unit\PaceUnit;

final readonly class ActivitySummary
{
    /**
     * @param ?float $distance [km]
     * @param float $duration [s]
     * @param ?int $heartRate [bpm]
     * @param ?int $elevation [m]
     * @param list<string>|null $geohashes
     */
    public function __construct(
        public int $id,
        public string $title,
        public LocalTime $time,
        public int $sportId,
        public string $sportName,
        public string $sportIcon,
        public PaceUnit $paceUnit,
        public float $duration,
        public ?float $distance = null,
        public ?int $heartRate = null,
        public ?int $elevation = null,
        public ?int $trimp = null,
        public ?array $geohashes = null
    ) {}

    public function hasDistance(): bool
    {
        return $this->distance !== null && $this->distance > 0.0;
    }

    /**
     * @return ?float [s/km]
     */
    public function pace(): ?float
    {
        return $this->hasDistance() ? $this->duration / $this->distance : null;
    }
}
