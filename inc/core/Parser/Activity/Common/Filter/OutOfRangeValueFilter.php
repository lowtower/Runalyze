<?php

namespace Runalyze\Parser\Activity\Common\Filter;

use Runalyze\Parser\Activity\Common\Data\ActivityData;
use Runalyze\Parser\Activity\Common\Data\ActivityDataContainer;
use Runalyze\Parser\Activity\Common\Data\FitDetails;
use Runalyze\Parser\Activity\Common\Data\WeatherData;
use Runalyze\Parser\Activity\Common\Exception\InvalidDataException;

class OutOfRangeValueFilter extends AbstractFilter
{
    /**
     * @var bool
     */
    protected $Strict;

    public function filter(ActivityDataContainer $container, bool $strict = false): void
    {
        $this->Strict = $strict;

        $this->checkActivityDataValues($container->ActivityData);
        $this->checkFitDetailsValues($container->FitDetails);
        $this->checkWeatherDataValues($container->WeatherData);
    }

    protected function checkActivityDataValues(ActivityData $activityData): void
    {
        $this->checkValue($activityData->Duration, 0.00, 999999.99, 'Duration');
        $this->checkValue($activityData->Distance, 0.00, 9999.99, 'Distance');
        $this->checkValue($activityData->EnergyConsumption, 1, 65535, 'EnergyConsumption');
        $this->checkValue($activityData->RPE, 1, 10, 'RPE');
        $this->checkValue($activityData->AvgHeartRate, 30, 240, 'AvgHeartRate');
        $this->checkValue($activityData->MaxHeartRate, 30, 240, 'MaxHeartRate');
        // #TSC: check calculated heart-rate of active rounds
        $this->checkValue($activityData->AvgHeartRateActive, 30, 240, 'AvgHeartRateActive');
        $this->checkValue($activityData->AvgRespirationRate, 5, 99, 'AvgRespirationRate');
        $this->checkValue($activityData->MaxRespirationRate, 5, 99, 'MaxRespirationRate');
        $this->checkValue($activityData->MaxHeartRateUser, 30, 240, 'MaxHeartRateUser');
        $this->checkValue($activityData->AvgVerticalOscillation, 0, 255, 'AvgVerticalOscillation');

        foreach ([
            'ElapsedTime' => 16777215,
            'Elevation' => 65535,
            'EnergyInRest' => 65535,
            'Trimp' => 65535,
            'AvgGroundContactTime' => 65535,
            'AvgGroundContactBalance' => 65535,
            'TotalStrokes' => 65535,
            'TotalCycles' => 65535,
        ] as $property => $maximum) {
            $this->checkValue($activityData->{$property}, 0, $maximum, $property);
        }
    }

    protected function checkFitDetailsValues(FitDetails $fitDetails): void
    {
        $this->checkValue($fitDetails->VO2maxEstimate, 0.0, 100.0, 'VO2maxEstimate');
        // #TSC: check training-effect benefit values to avoid db errors
        $this->checkValue($fitDetails->TrainingEffectBenefit, 0, 99, 'TrainingEffectBenefit');
        // #TSC: check training-effect values to avoid db errors; but import values higher than 5.0
        $this->checkValue($fitDetails->TrainingEffect, 0.0, 9.9, 'TrainingEffect');
        $this->checkValue($fitDetails->AnaerobicTrainingEffect, 0.0, 9.9, 'AnaerobicTrainingEffect');
        $this->checkValue($fitDetails->PerformanceCondition, 80, 120, 'PerformanceCondition');
        $this->checkValue($fitDetails->PerformanceConditionEnd, 80, 120, 'PerformanceConditionEnd');
        $this->checkValue($fitDetails->SelfEvaluationFeeling, 0, 100, 'SelfEvaluationFeeling');
        $this->checkValue($fitDetails->SelfEvaluationPerceivedEffort, 0, 100, 'SelfEvaluationPerceivedEffort');

        foreach (['RecoveryTime', 'HrvAnalysis', 'TotalAscent', 'TotalDescent', 'LoadPeak', 'StandTime', 'SweatLoss'] as $property) {
            $this->checkValue($fitDetails->{$property}, 0, 65535, $property);
        }
    }

    protected function checkWeatherDataValues(WeatherData $weatherData): void
    {
        $this->checkValue($weatherData->Temperature, -100, 100, 'Temperature');
        $this->checkValue($weatherData->WindSpeed, 0, 255, 'WindSpeed');
        $this->checkValue($weatherData->WindDirection, 0, 359, 'WindDirection');
        $this->checkValue($weatherData->Humidity, 0, 100, 'Humidity');
        $this->checkValue($weatherData->AirPressure, 870, 1090, 'AirPressure');
    }

    /**
     * @param mixed $value
     * @param mixed|null $minimum
     * @param mixed|null $maximum
     * @param string $label
     * @param mixed|null $default
     *
     * @throws InvalidDataException
     */
    protected function checkValue(&$value, $minimum, $maximum, $label, $default = null): void
    {
        if (
            $default !== $value && (
                ($maximum !== null && $value > $maximum)
                || ($minimum !== null && $value < $minimum)
            )
        ) {
            if ($this->Strict) {
                throw new InvalidDataException(sprintf(
                    'Out of range value detected: %s not in [%u, %u] for %s.',
                    $value,
                    $minimum,
                    $maximum,
                    $label
                ));
            }

            $this->logger->warning(sprintf(
                'Out of range value fixed: %s not in [%u, %u] for %s.',
                $value,
                $minimum,
                $maximum,
                $label
            ));
            $value = $default;
        }
    }
}
