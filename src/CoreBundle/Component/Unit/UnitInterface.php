<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Unit;

interface UnitInterface
{
    public function getAppendix(): string;

    public function fromBaseUnit(float $valueInBaseUnit): float;

    public function toBaseUnit(float $valueInThisUnit): float;
}
