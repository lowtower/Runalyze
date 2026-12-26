<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Unit;

/**
 * Base unit: kilocalories
 */
enum EnergyUnit: string implements UnitInterface
{
    use FactorConversionTrait;

    case Kilocalories = 'kcal';
    case Kilojoules = 'kJ';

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
        return $this === self::Kilojoules ? 4.1868 : 1.0;
    }
}
