<?php

declare(strict_types=1);

namespace App\Component\Activity\TrainingView\Table;

/**
 * Lengths of the bars that compare paces with a reference, e.g. the average.
 */
final readonly class PaceDeviations
{
    /**
     * Share of the reference for a full bar, unless a pace differs more. An even pace has short bars.
     */
    private const float MINIMAL_SCALE = 0.1;

    /**
     * @param array<int, int|null> $paces [s/km]
     * @return array<int, int|null> [%] from -100 (slowest) to 100 (fastest), null without a pace
     */
    public static function percentages(array $paces, int $reference): array
    {
        if ($reference <= 0) {
            return array_map(static fn (): null => null, $paces);
        }

        $deviations = array_map(static fn (?int $pace): ?int => $pace > 0 ? $reference - $pace : null, $paces);
        $scale = max([self::MINIMAL_SCALE * $reference, ...array_map(abs(...), array_filter($deviations, is_int(...)))]);

        return array_map(static fn (?int $deviation): ?int => $deviation === null ? null : (int) round(100 * $deviation / $scale), $deviations);
    }
}
