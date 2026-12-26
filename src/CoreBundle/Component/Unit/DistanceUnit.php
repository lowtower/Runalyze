<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Unit;

/**
 * Base unit: kilometer
 */
enum DistanceUnit: string implements FormattableUnitInterface
{
    use FactorConversionTrait;

    case Kilometer = 'km';
    case Meter = 'm';
    case Miles = 'mi';
    case Feet = 'ft';

    public function getAppendix(): string
    {
        return $this->value;
    }

    public function getDecimals(): ?int
    {
        return $this === self::Kilometer ? 2 : null;
    }

    private function factor(): float
    {
        return match ($this) {
            self::Kilometer => 1.0,
            self::Meter => 1000.0,
            self::Miles => 0.621371192,
            self::Feet => 3280.84,
        };
    }
}
