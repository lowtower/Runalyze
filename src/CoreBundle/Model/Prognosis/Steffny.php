<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Model\Prognosis;

/**
 * Prognosis by Herbert Steffny, see page 136 of "Das große Laufbuch"
 *
 * The pace is interpolated linearly between the distances given in the book, e.g. to predict a 7.5k-race from 5k in
 * 20:00 (4:00/km), look at 10k performance (41:00, 4:06/km) and predict 4:03/km and therefore 30:23.
 */
final readonly class Steffny implements PrognosisInterface
{
    private const float HALF_MARATHON = 21.0975;

    private const float MARATHON = 42.195;

    private const float MINIMAL_PACE_FOR_10K = 150.0;

    /**
     * [s/km]
     */
    private float $paceFor10k;

    /**
     * @param float $referenceDistance [km]
     * @param float $referenceTime [s]
     */
    public function __construct(float $referenceDistance = 0.0, float $referenceTime = 0.0)
    {
        $this->paceFor10k = $referenceDistance > 0.0 ? self::paceFor10k($referenceDistance, $referenceTime / $referenceDistance) : 0.0;
    }

    public function areValuesValid(): bool
    {
        return $this->paceFor10k > self::MINIMAL_PACE_FOR_10K;
    }

    public function getSeconds(float $distance): float
    {
        $timeFor5k = (10.0 * $this->paceFor10k - 60.0) / 2.0;
        $timeFor3k = $timeFor5k / 1.666 - 20.0;
        $timeFor1500m = ($timeFor3k - 20.0) / 2.0;
        $timeForHalfMarathon = 10.0 * $this->paceFor10k * 2.21;
        $timeForMarathon = $timeForHalfMarathon * 2.11;
        $timeFor100k = $timeForMarathon * 3.0 - max(0.0, 3.0 * 3600.0 - $timeForMarathon);

        return $distance * self::interpolatePace($distance, [
            [1.5, $timeFor1500m / 1.5],
            [3.0, $timeFor3k / 3.0],
            [5.0, $timeFor5k / 5.0],
            [10.0, $this->paceFor10k],
            [self::HALF_MARATHON, $timeForHalfMarathon / self::HALF_MARATHON],
            [self::MARATHON, $timeForMarathon / self::MARATHON],
            [100.0, $timeFor100k / 100.0],
        ]);
    }

    /**
     * Converts the result step by step to the next distance given in the book, results from 7.5 to 15.55 km are used as they are.
     */
    private static function paceFor10k(float $distance, float $pace): float
    {
        if ($distance <= 2.25) {
            $pace = (1.5 * $pace * 2.0 + 20.0) / 3.0;
        }

        if ($distance <= 4.0) {
            $pace = (3.0 * $pace + 20.0) * 1.666 / 5.0;
        }

        if ($distance <= 7.5) {
            $pace = (5.0 * $pace * 2.0 + 60.0) / 10.0;
        }

        if ($distance >= 31.6) {
            $pace = self::MARATHON * $pace / 2.11 / self::HALF_MARATHON;
        }

        if ($distance >= 15.55) {
            $pace = self::HALF_MARATHON * $pace / 2.21 / 10.0;
        }

        return $pace;
    }

    /**
     * @param non-empty-list<array{float, float}> $paces distance [km] and pace [s/km], ascending by distance
     */
    private static function interpolatePace(float $distance, array $paces): float
    {
        [$previousDistance, $previousPace] = $paces[0];

        foreach ($paces as [$nextDistance, $nextPace]) {
            if ($distance <= $nextDistance) {
                return $nextDistance > $previousDistance && $distance > $previousDistance
                    ? $previousPace + ($nextPace - $previousPace) * ($distance - $previousDistance) / ($nextDistance - $previousDistance)
                    : $previousPace;
            }

            $previousDistance = $nextDistance;
            $previousPace = $nextPace;
        }

        return $previousPace;
    }
}
