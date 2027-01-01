<?php

declare(strict_types=1);

namespace App\Component\Activity\BestEffort;

final readonly class BestEffortResult
{
    /**
     * @param int $length [m] or [s], depending on the type
     * @param float $value [s], [m] or [W], depending on the type
     */
    public function __construct(
        public BestEffortType $type,
        public int $length,
        public float $value
    ) {}
}
