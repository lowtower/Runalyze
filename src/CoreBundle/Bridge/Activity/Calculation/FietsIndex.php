<?php

declare(strict_types=1);

namespace Runalyze\Bundle\CoreBundle\Bridge\Activity\Calculation;

/**
 * @see https://www.pjammcycling.com/fiets-index.html
 */
class FietsIndex
{
    private const float MAXIMAL_GRADIENT = 0.25;

    /**
     * @param float $distance [km]
     * @param float $elevation [m]
     * @param int $altitudeAtTop [m]
     */
    public function getScoreFor(float $distance, float $elevation, int $altitudeAtTop = 0): float
    {
        if ($elevation < 0) {
            return 0.0;
        }

        return $this->addScoreForAltitude($elevation * $elevation / ($distance * 10000), $altitudeAtTop);
    }

    /**
     * @param array<array{float, float}> $distancesAndGradients [[km, gradient in 0.00 .. 1.00], ...]
     * @param int $altitudeAtTop [m]
     */
    public function getScoreForProfile(array $distancesAndGradients, int $altitudeAtTop = 0): float
    {
        $score = 0.0;

        foreach ($distancesAndGradients as [$distance, $gradient]) {
            $score += $this->getScoreFor($distance, $distance * min(self::MAXIMAL_GRADIENT, $gradient) * 1000);
        }

        return $this->addScoreForAltitude($score, $altitudeAtTop);
    }

    private function addScoreForAltitude(float $score, int $altitudeAtTop): float
    {
        return min($score + max(0, ($altitudeAtTop - 1000) / 1000), 1.5 * $score);
    }
}
