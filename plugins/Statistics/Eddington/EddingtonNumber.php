<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\Eddington;

/**
 * The largest number E with a value of at least E on at least E days.
 */
final readonly class EddingtonNumber
{
    public int $value;

    public int $missingDaysForNext;

    /**
     * @param array<float> $values one total per day
     */
    public function __construct(array $values)
    {
        rsort($values);
        $number = 0;
        while (isset($values[$number]) && $values[$number] >= $number + 1) {
            ++$number;
        }

        $next = $number + 1;
        $this->value = $number;
        $this->missingDaysForNext = $next - count(array_filter($values, static fn (float $value): bool => $value >= $next));
    }
}
