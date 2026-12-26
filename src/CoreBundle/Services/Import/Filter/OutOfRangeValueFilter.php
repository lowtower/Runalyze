<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\Import\Filter;

use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherData;
use Runalyze\Bundle\CoreBundle\Services\Import\Data\ActivityData;
use Runalyze\Bundle\CoreBundle\Services\Import\Data\ActivityDataContainer;
use Runalyze\Bundle\CoreBundle\Services\Import\Data\FitDetails;
use Runalyze\Bundle\CoreBundle\Services\Import\Exception\InvalidDataException;

/**
 * Removes values that are implausible or do not fit into the database column.
 */
final class OutOfRangeValueFilter extends AbstractFilter
{
    private const array ACTIVITY_LIMITS = [
        'Duration' => [0, 999999.99],
        'Distance' => [0, 9999.99],
        'EnergyConsumption' => [1, 65535],
        'RPE' => [1, 10],
        'AvgHeartRate' => [30, 240],
        'MaxHeartRate' => [30, 240],
        'AvgHeartRateActive' => [30, 240],
        'AvgRespirationRate' => [5, 99],
        'MaxRespirationRate' => [5, 99],
        'MaxHeartRateUser' => [30, 240],
        'AvgVerticalOscillation' => [0, 255],
        'ElapsedTime' => [0, 16777215],
        'Elevation' => [0, 65535],
        'EnergyInRest' => [0, 65535],
        'Trimp' => [0, 65535],
        'AvgGroundContactTime' => [0, 65535],
        'AvgGroundContactBalance' => [0, 65535],
        'TotalStrokes' => [0, 65535],
        'TotalCycles' => [0, 65535],
    ];

    /**
     * Training effects above 5.0 are not official, but some files contain them.
     */
    private const array FIT_LIMITS = [
        'VO2maxEstimate' => [0, 100],
        'TrainingEffectBenefit' => [0, 99],
        'TrainingEffect' => [0, 9.9],
        'AnaerobicTrainingEffect' => [0, 9.9],
        'PerformanceCondition' => [80, 120],
        'PerformanceConditionEnd' => [80, 120],
        'SelfEvaluationFeeling' => [0, 100],
        'SelfEvaluationPerceivedEffort' => [0, 100],
        'RecoveryTime' => [0, 65535],
        'HrvAnalysis' => [0, 65535],
        'TotalAscent' => [0, 65535],
        'TotalDescent' => [0, 65535],
        'LoadPeak' => [0, 65535],
        'StandTime' => [0, 65535],
        'SweatLoss' => [0, 65535],
    ];

    private const array WEATHER_LIMITS = [
        'Temperature' => [-100, 100],
        'WindSpeed' => [0, 255],
        'WindDirection' => [0, 359],
        'Humidity' => [0, 100],
        'AirPressure' => [870, 1090],
    ];

    public function filter(ActivityDataContainer $container, bool $strict = false): void
    {
        $this->checkValues($container->ActivityData, self::ACTIVITY_LIMITS, $strict);
        $this->checkValues($container->FitDetails, self::FIT_LIMITS, $strict);
        $this->checkValues($container->WeatherData, self::WEATHER_LIMITS, $strict);
    }

    /**
     * @param array<string, array{int|float, int|float}> $limits
     * @throws InvalidDataException
     */
    private function checkValues(ActivityData|FitDetails|WeatherData $data, array $limits, bool $strict): void
    {
        foreach ($limits as $property => [$minimum, $maximum]) {
            $value = $data->{$property};
            if ($value === null || ($value >= $minimum && $value <= $maximum)) {
                continue;
            }

            $details = sprintf('%s not in [%d, %d] for %s.', $value, $minimum, $maximum, $property);
            if ($strict) {
                throw new InvalidDataException('Out of range value detected: ' . $details);
            }

            $this->logger->warning('Out of range value fixed: ' . $details);
            $data->{$property} = null;
        }
    }
}
