<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Activity\Weather;

final class WeatherData
{
    public string $Condition = '';

    public ?int $InternalConditionId = null;

    /**
     * @var int|float|null [°C]
     */
    public int|float|null $Temperature = null;

    /**
     * @var int|float|null [km/h]
     */
    public int|float|null $WindSpeed = null;

    /**
     * @var int|null [°]
     */
    public ?int $WindDirection = null;

    /**
     * @var int|null [%]
     */
    public ?int $Humidity = null;

    /**
     * @var int|float|null [hPa]
     */
    public int|float|null $AirPressure = null;

    /**
     * @see WeatherSource
     */
    public ?int $Source = null;

    public function isEmpty(): bool
    {
        return
            $this->Condition === ''
            && $this->InternalConditionId === null
            && $this->Temperature === null
            && $this->WindSpeed === null
            && $this->WindDirection === null
            && $this->Humidity === null
            && $this->AirPressure === null
        ;
    }

    public function hasNoUsableData(): bool
    {
        return
            ($this->InternalConditionId === null || $this->InternalConditionId === WeatherCondition::Unknown->value)
            && $this->Temperature === null
            && $this->WindSpeed === null
            && $this->WindDirection === null
            && $this->Humidity === null
            && $this->AirPressure === null
        ;
    }

    /**
     * Takes over the values that are missing here.
     */
    public function fillFrom(self $other): void
    {
        if ($this->Condition === '') {
            $this->Condition = $other->Condition;
        }

        foreach (get_object_vars($other) as $property => $value) {
            $this->{$property} ??= $value;
        }
    }
}
