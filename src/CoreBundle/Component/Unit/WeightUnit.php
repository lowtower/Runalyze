<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Unit;

/**
 * Base unit: kilogram
 */
enum WeightUnit: string implements UnitInterface
{
    use FactorConversionTrait;

    case Kilogram = 'kg';
    case Pounds = 'lbs';
    case Stones = 'st';

    public function getAppendix(): string
    {
        return $this->value;
    }

    public function getDecimals(): null
    {
        return null;
    }

    private function factor(): float
    {
        return match ($this) {
            self::Kilogram => 1.0,
            self::Pounds => 2.204622,
            self::Stones => 0.157473,
        };
    }
}
