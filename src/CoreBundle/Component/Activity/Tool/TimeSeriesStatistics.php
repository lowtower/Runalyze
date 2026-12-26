<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Tool;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Activity\Data\TrackSeries;
use Runalyze\Bundle\CoreBundle\Component\Math\Distribution;

final readonly class TimeSeriesStatistics
{
    private const array KEYS = [
        TrackSeries::PACE,
        TrackSeries::HEARTRATE,
        TrackSeries::CADENCE,
        TrackSeries::STRIDE_LENGTH,
        TrackSeries::POWER,
        TrackSeries::GROUNDCONTACT,
        TrackSeries::GROUNDCONTACT_BALANCE,
        TrackSeries::VERTICAL_OSCILLATION,
        TrackSeries::VERTICAL_RATIO,
        TrackSeries::FOOTSTRIKE_TYPE_LEFT,
        TrackSeries::FOOTSTRIKE_TYPE_RIGHT,
        TrackSeries::SMO2_0,
        TrackSeries::SMO2_1,
        TrackSeries::THB_0,
        TrackSeries::THB_1,
    ];

    /**
     * Series with one decimal, their statistics are calculated for ten times the value
     */
    private const array KEYS_WITH_DECIMAL = [
        TrackSeries::IMPACT_GS_LEFT,
        TrackSeries::IMPACT_GS_RIGHT,
        TrackSeries::BRAKING_GS_LEFT,
        TrackSeries::BRAKING_GS_RIGHT,
        TrackSeries::PRONATION_EXCURSION_LEFT,
        TrackSeries::PRONATION_EXCURSION_RIGHT,
    ];

    /**
     * @var array<string, Distribution>
     */
    private array $distributions;

    /**
     * @throws InvalidArgumentException
     */
    public function __construct(TrackSeries $trackdata)
    {
        if (! $trackdata->has(TrackSeries::TIME)) {
            throw new InvalidArgumentException('Provided trackdata object must have time array.');
        }

        $time = $trackdata->get(TrackSeries::TIME);
        $distributions = [];

        foreach ([...self::KEYS, ...self::KEYS_WITH_DECIMAL] as $key) {
            if ($trackdata->has($key)) {
                $values = $trackdata->get($key);

                if (in_array($key, self::KEYS_WITH_DECIMAL, true)) {
                    $values = array_map(static fn ($value): int => (int) round($value * 10), $values);
                }

                $distributions[$key] = Distribution::fromTimeSeries($values, $time)->withoutZero();
            }
        }

        $this->distributions = array_filter($distributions, static fn (Distribution $distribution): bool => ! $distribution->isEmpty());
    }

    public function hasStatisticsFor(string $key): bool
    {
        return isset($this->distributions[$key]);
    }

    /**
     * @throws InvalidArgumentException
     */
    public function getStatisticsFor(string $key): Distribution
    {
        return $this->distributions[$key] ?? throw new InvalidArgumentException('No statistics available for "' . $key . '".');
    }

    public function hasStatisticsForPace(): bool
    {
        return $this->hasStatisticsFor(TrackSeries::PACE);
    }

    public function getStatisticsForPace(): Distribution
    {
        return $this->getStatisticsFor(TrackSeries::PACE);
    }

    public function hasStatisticsForHeartRate(): bool
    {
        return $this->hasStatisticsFor(TrackSeries::HEARTRATE);
    }

    public function getStatisticsForHeartRate(): Distribution
    {
        return $this->getStatisticsFor(TrackSeries::HEARTRATE);
    }

    public function hasStatisticsForCadence(): bool
    {
        return $this->hasStatisticsFor(TrackSeries::CADENCE);
    }

    public function getStatisticsForCadence(): Distribution
    {
        return $this->getStatisticsFor(TrackSeries::CADENCE);
    }

    public function hasStatisticsForStrideLength(): bool
    {
        return $this->hasStatisticsFor(TrackSeries::STRIDE_LENGTH);
    }

    public function getStatisticsForStrideLength(): Distribution
    {
        return $this->getStatisticsFor(TrackSeries::STRIDE_LENGTH);
    }

    public function hasStatisticsForPower(): bool
    {
        return $this->hasStatisticsFor(TrackSeries::POWER);
    }

    public function getStatisticsForPower(): Distribution
    {
        return $this->getStatisticsFor(TrackSeries::POWER);
    }

    public function hasStatisticsForGroundcontact(): bool
    {
        return $this->hasStatisticsFor(TrackSeries::GROUNDCONTACT);
    }

    public function getStatisticsForGroundcontact(): Distribution
    {
        return $this->getStatisticsFor(TrackSeries::GROUNDCONTACT);
    }

    public function hasStatisticsForGroundcontactBalance(): bool
    {
        return $this->hasStatisticsFor(TrackSeries::GROUNDCONTACT_BALANCE);
    }

    public function getStatisticsForGroundcontactBalance(): Distribution
    {
        return $this->getStatisticsFor(TrackSeries::GROUNDCONTACT_BALANCE);
    }

    public function hasStatisticsForVerticalOscillation(): bool
    {
        return $this->hasStatisticsFor(TrackSeries::VERTICAL_OSCILLATION);
    }

    public function getStatisticsForVerticalOscillation(): Distribution
    {
        return $this->getStatisticsFor(TrackSeries::VERTICAL_OSCILLATION);
    }

    public function hasStatisticsForVerticalRatio(): bool
    {
        return $this->hasStatisticsFor(TrackSeries::VERTICAL_RATIO);
    }

    public function getStatisticsForVerticalRatio(): Distribution
    {
        return $this->getStatisticsFor(TrackSeries::VERTICAL_RATIO);
    }

    public function hasStatisticsForSaturatedHemoglobin(): bool
    {
        return $this->hasStatisticsFor(TrackSeries::SMO2_0);
    }

    public function getStatisticsForSaturatedHemoglobin(): Distribution
    {
        return $this->getStatisticsFor(TrackSeries::SMO2_0);
    }

    public function hasStatisticsForSaturatedHemoglobin2(): bool
    {
        return $this->hasStatisticsFor(TrackSeries::SMO2_1);
    }

    public function getStatisticsForSaturatedHemoglobin2(): Distribution
    {
        return $this->getStatisticsFor(TrackSeries::SMO2_1);
    }

    public function hasStatisticsForTotalHemoglobin(): bool
    {
        return $this->hasStatisticsFor(TrackSeries::THB_0);
    }

    public function getStatisticsForTotalHemoglobin(): Distribution
    {
        return $this->getStatisticsFor(TrackSeries::THB_0);
    }

    public function hasStatisticsForTotalHemoglobin2(): bool
    {
        return $this->hasStatisticsFor(TrackSeries::THB_1);
    }

    public function getStatisticsForTotalHemoglobin2(): Distribution
    {
        return $this->getStatisticsFor(TrackSeries::THB_1);
    }

    public function hasStatisticsForImpactGsLeft(): bool
    {
        return $this->hasStatisticsFor(TrackSeries::IMPACT_GS_LEFT);
    }

    public function getStatisticsForImpactGsLeft(): Distribution
    {
        return $this->getStatisticsFor(TrackSeries::IMPACT_GS_LEFT);
    }

    public function hasStatisticsForImpactGsRight(): bool
    {
        return $this->hasStatisticsFor(TrackSeries::IMPACT_GS_RIGHT);
    }

    public function getStatisticsForImpactGsRight(): Distribution
    {
        return $this->getStatisticsFor(TrackSeries::IMPACT_GS_RIGHT);
    }

    public function hasStatisticsForBrakingGsLeft(): bool
    {
        return $this->hasStatisticsFor(TrackSeries::BRAKING_GS_LEFT);
    }

    public function getStatisticsForBrakingGsLeft(): Distribution
    {
        return $this->getStatisticsFor(TrackSeries::BRAKING_GS_LEFT);
    }

    public function hasStatisticsForBrakingGsRight(): bool
    {
        return $this->hasStatisticsFor(TrackSeries::BRAKING_GS_RIGHT);
    }

    public function getStatisticsForBrakingGsRight(): Distribution
    {
        return $this->getStatisticsFor(TrackSeries::BRAKING_GS_RIGHT);
    }

    public function hasStatisticsForFootstrikeTypeLeft(): bool
    {
        return $this->hasStatisticsFor(TrackSeries::FOOTSTRIKE_TYPE_LEFT);
    }

    public function getStatisticsForFootstrikeTypeLeft(): Distribution
    {
        return $this->getStatisticsFor(TrackSeries::FOOTSTRIKE_TYPE_LEFT);
    }

    public function hasStatisticsForFootstrikeTypeRight(): bool
    {
        return $this->hasStatisticsFor(TrackSeries::FOOTSTRIKE_TYPE_RIGHT);
    }

    public function getStatisticsForFootstrikeTypeRight(): Distribution
    {
        return $this->getStatisticsFor(TrackSeries::FOOTSTRIKE_TYPE_RIGHT);
    }

    public function hasStatisticsForPronationExcursionLeft(): bool
    {
        return $this->hasStatisticsFor(TrackSeries::PRONATION_EXCURSION_LEFT);
    }

    public function getStatisticsForPronationExcursionLeft(): Distribution
    {
        return $this->getStatisticsFor(TrackSeries::PRONATION_EXCURSION_LEFT);
    }

    public function hasStatisticsForPronationExcursionRight(): bool
    {
        return $this->hasStatisticsFor(TrackSeries::PRONATION_EXCURSION_RIGHT);
    }

    public function getStatisticsForPronationExcursionRight(): Distribution
    {
        return $this->getStatisticsFor(TrackSeries::PRONATION_EXCURSION_RIGHT);
    }
}
