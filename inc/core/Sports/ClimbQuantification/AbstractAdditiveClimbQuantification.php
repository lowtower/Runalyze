<?php

namespace Runalyze\Sports\ClimbQuantification;

abstract class AbstractAdditiveClimbQuantification implements AdditiveClimbQuantificationInterface
{
    protected float $MaximalGradient = 0.25;

    /**
     * @param array<int, array{float|int, float|int}> $distancesAndGradients
     */
    public function getScoreForProfile(array $distancesAndGradients, int $altitudeAtTop = 0): float
    {
        $numSegments = count($distancesAndGradients);
        $score = 0.0;

        for ($i = 0; $i < $numSegments; ++$i) {
            $score += $this->getScoreFor(
                $distancesAndGradients[$i][0],
                $distancesAndGradients[$i][0] * min($this->MaximalGradient, $distancesAndGradients[$i][1]) * 1000,
                ($numSegments - 1 === $i) ? $altitudeAtTop : 0
            );
        }

        return $score;
    }

    public function setMaximalGradient(float $gradient): void
    {
        $this->MaximalGradient = $gradient;
    }

    public function getMaximalGradient(): float
    {
        return $this->MaximalGradient;
    }
}
