<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Tool;

use InvalidArgumentException;
use Runalyze\Bundle\CoreBundle\Component\Math\Distribution;
use Runalyze\Model\Trackdata\Entity as Trackdata;

final readonly class TimeSeriesStatistics
{
    private const array KEYS = [
        Trackdata::PACE,
        Trackdata::HEARTRATE,
        Trackdata::CADENCE,
        Trackdata::STRIDE_LENGTH,
        Trackdata::POWER,
        Trackdata::GROUNDCONTACT,
        Trackdata::GROUNDCONTACT_BALANCE,
        Trackdata::VERTICAL_OSCILLATION,
        Trackdata::VERTICAL_RATIO,
        Trackdata::FOOTSTRIKE_TYPE_LEFT,
        Trackdata::FOOTSTRIKE_TYPE_RIGHT,
        Trackdata::SMO2_0,
        Trackdata::SMO2_1,
        Trackdata::THB_0,
        Trackdata::THB_1,
    ];

    /**
     * Series with one decimal, their statistics are calculated for ten times the value
     */
    private const array KEYS_WITH_DECIMAL = [
        Trackdata::IMPACT_GS_LEFT,
        Trackdata::IMPACT_GS_RIGHT,
        Trackdata::BRAKING_GS_LEFT,
        Trackdata::BRAKING_GS_RIGHT,
        Trackdata::PRONATION_EXCURSION_LEFT,
        Trackdata::PRONATION_EXCURSION_RIGHT,
    ];

    /**
     * @var array<string, Distribution>
     */
    private array $distributions;

    /**
     * @throws InvalidArgumentException
     */
    public function __construct(Trackdata $trackdata)
    {
        if (! $trackdata->has(Trackdata::TIME)) {
            throw new InvalidArgumentException('Provided trackdata object must have time array.');
        }

        $time = $trackdata->get(Trackdata::TIME);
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
        return $this->hasStatisticsFor(Trackdata::PACE);
    }

    public function getStatisticsForPace(): Distribution
    {
        return $this->getStatisticsFor(Trackdata::PACE);
    }

    public function hasStatisticsForHeartRate(): bool
    {
        return $this->hasStatisticsFor(Trackdata::HEARTRATE);
    }

    public function getStatisticsForHeartRate(): Distribution
    {
        return $this->getStatisticsFor(Trackdata::HEARTRATE);
    }

    public function hasStatisticsForCadence(): bool
    {
        return $this->hasStatisticsFor(Trackdata::CADENCE);
    }

    public function getStatisticsForCadence(): Distribution
    {
        return $this->getStatisticsFor(Trackdata::CADENCE);
    }

    public function hasStatisticsForStrideLength(): bool
    {
        return $this->hasStatisticsFor(Trackdata::STRIDE_LENGTH);
    }

    public function getStatisticsForStrideLength(): Distribution
    {
        return $this->getStatisticsFor(Trackdata::STRIDE_LENGTH);
    }

    public function hasStatisticsForPower(): bool
    {
        return $this->hasStatisticsFor(Trackdata::POWER);
    }

    public function getStatisticsForPower(): Distribution
    {
        return $this->getStatisticsFor(Trackdata::POWER);
    }

    public function hasStatisticsForGroundcontact(): bool
    {
        return $this->hasStatisticsFor(Trackdata::GROUNDCONTACT);
    }

    public function getStatisticsForGroundcontact(): Distribution
    {
        return $this->getStatisticsFor(Trackdata::GROUNDCONTACT);
    }

    public function hasStatisticsForGroundcontactBalance(): bool
    {
        return $this->hasStatisticsFor(Trackdata::GROUNDCONTACT_BALANCE);
    }

    public function getStatisticsForGroundcontactBalance(): Distribution
    {
        return $this->getStatisticsFor(Trackdata::GROUNDCONTACT_BALANCE);
    }

    public function hasStatisticsForVerticalOscillation(): bool
    {
        return $this->hasStatisticsFor(Trackdata::VERTICAL_OSCILLATION);
    }

    public function getStatisticsForVerticalOscillation(): Distribution
    {
        return $this->getStatisticsFor(Trackdata::VERTICAL_OSCILLATION);
    }

    public function hasStatisticsForVerticalRatio(): bool
    {
        return $this->hasStatisticsFor(Trackdata::VERTICAL_RATIO);
    }

    public function getStatisticsForVerticalRatio(): Distribution
    {
        return $this->getStatisticsFor(Trackdata::VERTICAL_RATIO);
    }

    public function hasStatisticsForSaturatedHemoglobin(): bool
    {
        return $this->hasStatisticsFor(Trackdata::SMO2_0);
    }

    public function getStatisticsForSaturatedHemoglobin(): Distribution
    {
        return $this->getStatisticsFor(Trackdata::SMO2_0);
    }

    public function hasStatisticsForSaturatedHemoglobin2(): bool
    {
        return $this->hasStatisticsFor(Trackdata::SMO2_1);
    }

    public function getStatisticsForSaturatedHemoglobin2(): Distribution
    {
        return $this->getStatisticsFor(Trackdata::SMO2_1);
    }

    public function hasStatisticsForTotalHemoglobin(): bool
    {
        return $this->hasStatisticsFor(Trackdata::THB_0);
    }

    public function getStatisticsForTotalHemoglobin(): Distribution
    {
        return $this->getStatisticsFor(Trackdata::THB_0);
    }

    public function hasStatisticsForTotalHemoglobin2(): bool
    {
        return $this->hasStatisticsFor(Trackdata::THB_1);
    }

    public function getStatisticsForTotalHemoglobin2(): Distribution
    {
        return $this->getStatisticsFor(Trackdata::THB_1);
    }

    public function hasStatisticsForImpactGsLeft(): bool
    {
        return $this->hasStatisticsFor(Trackdata::IMPACT_GS_LEFT);
    }

    public function getStatisticsForImpactGsLeft(): Distribution
    {
        return $this->getStatisticsFor(Trackdata::IMPACT_GS_LEFT);
    }

    public function hasStatisticsForImpactGsRight(): bool
    {
        return $this->hasStatisticsFor(Trackdata::IMPACT_GS_RIGHT);
    }

    public function getStatisticsForImpactGsRight(): Distribution
    {
        return $this->getStatisticsFor(Trackdata::IMPACT_GS_RIGHT);
    }

    public function hasStatisticsForBrakingGsLeft(): bool
    {
        return $this->hasStatisticsFor(Trackdata::BRAKING_GS_LEFT);
    }

    public function getStatisticsForBrakingGsLeft(): Distribution
    {
        return $this->getStatisticsFor(Trackdata::BRAKING_GS_LEFT);
    }

    public function hasStatisticsForBrakingGsRight(): bool
    {
        return $this->hasStatisticsFor(Trackdata::BRAKING_GS_RIGHT);
    }

    public function getStatisticsForBrakingGsRight(): Distribution
    {
        return $this->getStatisticsFor(Trackdata::BRAKING_GS_RIGHT);
    }

    public function hasStatisticsForFootstrikeTypeLeft(): bool
    {
        return $this->hasStatisticsFor(Trackdata::FOOTSTRIKE_TYPE_LEFT);
    }

    public function getStatisticsForFootstrikeTypeLeft(): Distribution
    {
        return $this->getStatisticsFor(Trackdata::FOOTSTRIKE_TYPE_LEFT);
    }

    public function hasStatisticsForFootstrikeTypeRight(): bool
    {
        return $this->hasStatisticsFor(Trackdata::FOOTSTRIKE_TYPE_RIGHT);
    }

    public function getStatisticsForFootstrikeTypeRight(): Distribution
    {
        return $this->getStatisticsFor(Trackdata::FOOTSTRIKE_TYPE_RIGHT);
    }

    public function hasStatisticsForPronationExcursionLeft(): bool
    {
        return $this->hasStatisticsFor(Trackdata::PRONATION_EXCURSION_LEFT);
    }

    public function getStatisticsForPronationExcursionLeft(): Distribution
    {
        return $this->getStatisticsFor(Trackdata::PRONATION_EXCURSION_LEFT);
    }

    public function hasStatisticsForPronationExcursionRight(): bool
    {
        return $this->hasStatisticsFor(Trackdata::PRONATION_EXCURSION_RIGHT);
    }

    public function getStatisticsForPronationExcursionRight(): Distribution
    {
        return $this->getStatisticsFor(Trackdata::PRONATION_EXCURSION_RIGHT);
    }
}
