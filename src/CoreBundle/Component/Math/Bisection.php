<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Component\Math;

final readonly class Bisection
{
    /**
     * @param \Closure(float): float $function monotonic between the bounds
     */
    public function __construct(
        private \Closure $function,
        private float $epsilon = 0.01,
        private int $maximumIterations = 100
    ) {}

    /**
     * @return float argument for which the function returns the target, approximately
     */
    public function solve(float $target, float $lower, float $upper): float
    {
        $isDecreasing = ($this->function)($lower) > ($this->function)($upper);
        $current = ($lower + $upper) / 2;

        for ($i = 0; $i < $this->maximumIterations; ++$i) {
            $value = ($this->function)($current);

            if (abs($value - $target) < $this->epsilon) {
                break;
            }

            if ($isDecreasing ? $value < $target : $value > $target) {
                $upper = $current;
            } else {
                $lower = $current;
            }

            $current = ($lower + $upper) / 2;
        }

        return $current;
    }
}
