<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Services\ElevationCorrection\Strategy;

trait GuessUnknownValuesTrait
{
    /**
     * Replaces unknown altitudes by the previous known one, leading ones by the first known altitude.
     *
     * @param array<int|bool|null> $altitudes [m]
     * @return list<int|null> [m]
     */
    private function guessUnknown(array $altitudes, int|false $unknownValue): array
    {
        $lastKnown = null;
        $guessed = [];

        foreach ($altitudes as $altitude) {
            if (is_int($altitude) && $altitude !== $unknownValue) {
                $guessed = $lastKnown === null ? array_fill(0, count($guessed), $altitude) : $guessed;
                $lastKnown = $altitude;
            }

            $guessed[] = $lastKnown;
        }

        return $guessed;
    }
}
