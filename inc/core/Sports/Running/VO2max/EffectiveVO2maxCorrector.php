<?php

declare(strict_types=1);

namespace Runalyze\Sports\Running\VO2max;

class EffectiveVO2maxCorrector
{
    public function __construct(
        protected float $Factor = 1.0,
    ) {}

    public function factor(): float
    {
        return $this->Factor;
    }
}
