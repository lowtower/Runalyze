<?php

declare(strict_types=1);

namespace Runalyze\Plugins\Statistics\Eddington;

/**
 * The largest number E with a distance of at least E on at least E days.
 */
final readonly class EddingtonNumber
{
    public int $value;

    public int $missingDaysForNext;

    /**
     * @param array<float> $distances one total per day
     */
    public function __construct(array $distances)
    {
        rsort($distances);
        $value = 0;
        while (isset($distances[$value]) && $distances[$value] >= $value + 1) {
            ++$value;
        }

        $next = $value + 1;
        $this->value = $value;
        $this->missingDaysForNext = $next - count(array_filter($distances, static fn (float $distance): bool => $distance >= $next));
    }
}
