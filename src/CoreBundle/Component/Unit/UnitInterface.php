<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Unit;

interface UnitInterface
{
    public function getAppendix(): string;

    public function fromBaseUnit(float $valueInBaseUnit): float;

    public function toBaseUnit(float $valueInThisUnit): float;

    /**
     * @return ?int null if the unit does not suggest a number of decimals
     */
    public function getDecimals(): ?int;
}
