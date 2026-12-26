<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Unit;

/**
 * Base unit: degrees Celsius
 */
enum TemperatureUnit: string implements UnitInterface
{
    case Celsius = '°C';
    case Fahrenheit = '°F';

    public function getAppendix(): string
    {
        return $this->value;
    }

    public function fromBaseUnit(float $valueInBaseUnit): float
    {
        return $this === self::Fahrenheit ? $valueInBaseUnit * 1.8 + 32 : $valueInBaseUnit;
    }

    public function toBaseUnit(float $valueInThisUnit): float
    {
        return $this === self::Fahrenheit ? ($valueInThisUnit - 32) / 1.8 : $valueInThisUnit;
    }

    public function getDecimals(): null
    {
        return null;
    }
}
