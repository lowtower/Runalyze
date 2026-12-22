<?php

declare(strict_types=1);

/**
 * This file contains class::Lap
 * @package Runalyze\Data\Laps
 */

namespace Runalyze\Data\Laps;

use Runalyze\Activity\Duration;
use Runalyze\Activity\LapIntensity;
use Runalyze\Bundle\CoreBundle\Component\Activity\ActivityViewSettings;
use Runalyze\Bundle\CoreBundle\Component\Activity\PaceFormatter;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\Distance;
use Runalyze\Bundle\CoreBundle\Component\Activity\Value\HeartRate;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A single lap
 *
 * @author Hannes Christiansen
 * @package Runalyze\Data\Laps
 */
class Lap
{
    protected Duration $LapDuration;

    protected Distance $LapDistance;

    private readonly ?int $paceInSecondsPerKilometer;

    /**
     * #TSC Mode is the "old" name and i dont want to change it.
     * @var LapIntensity enum
     */
    protected LapIntensity $Mode;

    protected ?Duration $TrackDurationAtEnd = null;

    protected ?Distance $TrackDistanceAtEnd = null;

    protected ?HeartRate $HRavg = null;

    protected ?HeartRate $HRmax = null;

    /**
     * @var int|null [m]
     */
    protected ?int $ElevationUp = null;

    /**
     * @var int|null [m]
     */
    protected ?int $ElevationDown = null;

    /**
     * @var array<string, mixed>
     */
    protected array $AdditionalValues = [];

    protected \Runalyze\Athlete $Athlete;

    public function __construct(
        float $duration,
        float $distance,
        private readonly TranslatorInterface $translator,
        private readonly ActivityViewSettings $settings,
        ?LapIntensity $mode = null
    ) {
        $mode ??= LapIntensity::getInstanceActive();

        $this->setDuration($duration);
        $this->setDistance($distance);
        $this->setMode($mode);
        $this->paceInSecondsPerKilometer = $distance > 0.0 ? PaceFormatter::secondsPerKilometer($duration, $distance) : null;

        $this->Athlete = $this->settings->athlete();
    }

    /**
     * @param float $duration [s]
     */
    public function setDuration(float $duration): void
    {
        $this->LapDuration = new Duration($duration);
    }

    /**
     * @param float $distance [km]
     */
    public function setDistance(float $distance): void
    {
        $this->LapDistance = new Distance($this->translator, $distance, $this->settings->distanceUnitSystem());
    }

    public function setMode(LapIntensity $mode): void
    {
        $this->Mode = $mode;
    }

    public function getMode(): LapIntensity
    {
        return $this->Mode;
    }

    /**
     * @param float $duration [s]
     */
    public function setTrackDuration(float $duration): void
    {
        $this->TrackDurationAtEnd = new Duration($duration);
    }

    /**
     * @param float $distance [km]
     */
    public function setTrackDistance(float $distance): void
    {
        $this->TrackDistanceAtEnd = new Distance($this->translator, $distance, $this->settings->distanceUnitSystem());
    }

    public function setHR(?float $avg, ?float $max): void
    {
        $this->HRavg = new HeartRate($avg, $this->Athlete, $this->settings->heartRateUnit());
        $this->HRmax = new HeartRate($max, $this->Athlete, $this->settings->heartRateUnit());
    }

    /**
     * @param int $up [m]
     * @param int $down [m]
     */
    public function setElevation(int $up, int $down): void
    {
        $this->ElevationUp = $up;
        $this->ElevationDown = $down;
    }

    public function duration(): Duration
    {
        return $this->LapDuration;
    }

    public function distance(): Distance
    {
        return $this->LapDistance;
    }

    public function paceInSecondsPerKilometer(): ?int
    {
        return $this->paceInSecondsPerKilometer;
    }

    /**
     * @throws \RuntimeException if track duration was never set, check hasTrackValues() first
     */
    public function trackDuration(): Duration
    {
        if (! $this->TrackDurationAtEnd instanceof Duration) {
            throw new \RuntimeException('Track duration was never set for this lap. Call hasTrackValues() first.');
        }

        return $this->TrackDurationAtEnd;
    }

    /**
     * @throws \RuntimeException if track distance was never set, check hasTrackValues() first
     */
    public function trackDistance(): Distance
    {
        if (! $this->TrackDistanceAtEnd instanceof Distance) {
            throw new \RuntimeException('Track distance was never set for this lap. Call hasTrackValues() first.');
        }

        return $this->TrackDistanceAtEnd;
    }

    public function hasTrackValues(): bool
    {
        return $this->TrackDurationAtEnd instanceof Duration;
    }

    public function isActive(): bool
    {
        return $this->Mode->isNotRest();
    }

    public function hasHR(): bool
    {
        return $this->HRavg instanceof HeartRate;
    }

    /**
     * @throws \RuntimeException if HR was never set, check hasHR() first
     */
    public function HRavg(): HeartRate
    {
        if (! $this->HRavg instanceof HeartRate) {
            throw new \RuntimeException('HR was never set for this lap. Call hasHR() first.');
        }

        return $this->HRavg;
    }

    /**
     * @throws \RuntimeException if HR was never set, check hasHR() first
     */
    public function HRmax(): HeartRate
    {
        if (! $this->HRmax instanceof HeartRate) {
            throw new \RuntimeException('HR was never set for this lap. Call hasHR() first.');
        }

        return $this->HRmax;
    }

    public function hasElevation(): bool
    {
        return $this->ElevationUp !== null;
    }

    /**
     * @return int [m]
     */
    public function elevationUp(): int
    {
        return $this->ElevationUp ?? 0;
    }

    /**
     * @return int [m]
     */
    public function elevationDown(): int
    {
        return $this->ElevationDown ?? 0;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function setAdditionalValues(array $data): void
    {
        $this->AdditionalValues = $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function additionalValues(): array
    {
        return $this->AdditionalValues;
    }

    /**
     * @param mixed $value
     */
    public function setAdditionalValue(string $key, $value): void
    {
        $this->AdditionalValues[$key] = $value;
    }

    public function hasAdditionalValue(string $key): bool
    {
        return isset($this->AdditionalValues[$key]);
    }

    /**
     * @return mixed
     */
    public function additionalValue(string $key)
    {
        return $this->AdditionalValues[$key];
    }
}
