<?php

declare(strict_types=1);

namespace Runalyze\Parser\Activity\Common\Data;

use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherCondition;
use Runalyze\Bundle\CoreBundle\Component\Activity\Weather\WeatherSource;

class WeatherData
{
    public string $Condition = '';

    public ?int $InternalConditionId = null;

    /**
     * @var null|int|float
     */
    public $Temperature;

    /**
     * @var null|int|float [km/h]
     */
    public $WindSpeed;

    /**
     * @var null|int [°]
     */
    public ?int $WindDirection = null;

    /**
     * @var null|int [%]
     */
    public ?int $Humidity = null;

    /**
     * @var null|int|float [hPa]
     */
    public $AirPressure;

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
}
