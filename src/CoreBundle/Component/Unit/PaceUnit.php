<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Unit;

/**
 * Base unit: seconds per kilometer
 *
 * The values are stored in the database.
 */
enum PaceUnit: int implements FormattableUnitInterface
{
    case SecondsPerKilometer = 0;
    case SecondsPerMile = 1;
    case SecondsPer500m = 2;
    case SecondsPer500y = 3;
    case SecondsPer100m = 4;
    case SecondsPer100y = 5;
    case KilometerPerHour = 6;
    case MilesPerHour = 7;
    case MeterPerSecond = 8;

    private const float MILES_PER_KILOMETER = 0.621371192;

    private const float YARDS_PER_METER = 1.0936133;

    public function isTimeFormat(): bool
    {
        return match ($this) {
            self::KilometerPerHour, self::MilesPerHour, self::MeterPerSecond => false,
            default => true,
        };
    }

    public function getAppendix(): string
    {
        return match ($this) {
            self::SecondsPerKilometer => '/km',
            self::SecondsPerMile => '/mi',
            self::SecondsPer500m => '/500m',
            self::SecondsPer500y => '/500y',
            self::SecondsPer100m => '/100m',
            self::SecondsPer100y => '/100y',
            self::KilometerPerHour => 'km/h',
            self::MilesPerHour => 'mph',
            self::MeterPerSecond => 'm/s',
        };
    }

    public function getLabel(): string
    {
        return ($this->isTimeFormat() ? 'min' : '') . $this->getAppendix();
    }

    public function fromBaseUnit(float $valueInBaseUnit): float
    {
        if ($this->isTimeFormat()) {
            return $valueInBaseUnit * $this->valueForOneSecondPerKilometer();
        }

        return $valueInBaseUnit === 0.0 ? 0.0 : $this->valueForOneSecondPerKilometer() / $valueInBaseUnit;
    }

    public function toBaseUnit(float $valueInThisUnit): float
    {
        return $this->isTimeFormat() ? $valueInThisUnit / $this->valueForOneSecondPerKilometer() : $this->fromBaseUnit($valueInThisUnit);
    }

    public function getDecimals(): ?int
    {
        return $this->isTimeFormat() ? null : 1;
    }

    private function valueForOneSecondPerKilometer(): float
    {
        return match ($this) {
            self::SecondsPerKilometer => 1.0,
            self::SecondsPerMile => 1.0 / self::MILES_PER_KILOMETER,
            self::SecondsPer500m => 0.5,
            self::SecondsPer500y => 0.5 / self::YARDS_PER_METER,
            self::SecondsPer100m => 0.1,
            self::SecondsPer100y => 0.1 / self::YARDS_PER_METER,
            self::KilometerPerHour => 3600.0,
            self::MilesPerHour => 3600.0 * self::MILES_PER_KILOMETER,
            self::MeterPerSecond => 1000.0,
        };
    }
}
