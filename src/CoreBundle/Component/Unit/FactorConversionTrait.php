<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Unit;

trait FactorConversionTrait
{
    public function fromBaseUnit(float $valueInBaseUnit): float
    {
        return $valueInBaseUnit * $this->factor();
    }

    public function toBaseUnit(float $valueInThisUnit): float
    {
        return $valueInThisUnit / $this->factor();
    }

    abstract private function factor(): float;
}
