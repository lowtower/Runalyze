<?php

declare(strict_types=1);

namespace App\Component\Unit;

interface FormattableUnitInterface extends UnitInterface
{
    /**
     * @return ?int null if the unit does not suggest a number of decimals
     */
    public function getDecimals(): ?int;
}
